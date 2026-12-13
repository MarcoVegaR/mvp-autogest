-- PRD-15.01: contrato de extracción SIGA v1 para Chacao.
\set ON_ERROR_STOP on

BEGIN;

\if :{?siga_target_database}
    SELECT current_database() = :'siga_target_database' AS siga_target_confirmed
    \gset
\else
    \set siga_target_confirmed false
\endif

\if :siga_target_confirmed
\else
    DO $$ BEGIN RAISE EXCEPTION 'Indique la base SIGA conectada en siga_target_database'; END $$;
\endif

-- La credencial se solicita solo al crear el rol. La rotación corresponde al DBA.
SELECT NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'autogest_siga_reader') AS siga_reader_is_new
\gset

\if :siga_reader_is_new
    \unset siga_reader_password
    \getenv siga_reader_password SIGA_READER_PASSWORD
    \if :{?siga_reader_password}
        SELECT length(:'siga_reader_password') >= 16 AS siga_reader_password_valid
        \gset
    \else
        \set siga_reader_password_valid false
    \endif

    \if :siga_reader_password_valid
        SET LOCAL password_encryption = 'scram-sha-256';
        CREATE ROLE autogest_siga_reader LOGIN
            NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS
            PASSWORD :'siga_reader_password';
    \else
        DO $$ BEGIN RAISE EXCEPTION 'Defina SIGA_READER_PASSWORD (mínimo 16 caracteres) para crear el lector SIGA'; END $$;
    \endif
    \unset siga_reader_password
\endif

-- No usar CASCADE: dependencias externas deben revisarse antes de reemplazar vistas.
DROP VIEW IF EXISTS public.autogest_arc_report;
DROP MATERIALIZED VIEW IF EXISTS public.autogest_arc_report_data;
DROP VIEW IF EXISTS public.autogest_arc_anual;
DROP VIEW IF EXISTS public.autogest_arc_mensual;
DROP VIEW IF EXISTS public.autogest_recibos_det;
DROP VIEW IF EXISTS public.autogest_recibos_enc;
DROP VIEW IF EXISTS public.autogest_nominas_estado;
DROP VIEW IF EXISTS public.autogest_empleados;

CREATE VIEW public.autogest_empleados AS
WITH RECURSIVE current_positions AS (
    SELECT p.*, count(*) FILTER (WHERE p.principal = 1) OVER (PARTITION BY p.inst, p.ced_tra) AS primary_count
    FROM public.rhpuestos p
    WHERE p.inst = '0000000001' AND p.status IN ('AC', 'CT')
        AND nullif(p.fvigencia::date, DATE '1900-01-01') <= CURRENT_DATE
        AND (nullif(p.fcaducid::date, DATE '1900-01-01') IS NULL OR p.fcaducid::date >= CURRENT_DATE)
), location_path (location_code, node_code, parent_code, node_name, depth, visited) AS (
    SELECT DISTINCT e.ubicacion::text, location.id::text, location.parent::text,
        nullif(btrim(location.text), ''), 0, ARRAY[location.id::text]
    FROM current_positions p
    JOIN public.rhestrucat e ON e.inst = p.inst AND e.id_estruct = p.id_est_pre
    JOIN public.matree location ON location.id = e.ubicacion
    UNION ALL
    SELECT path.location_code, parent.id::text, parent.parent::text,
        nullif(btrim(parent.text), ''), path.depth + 1, path.visited || parent.id::text
    FROM location_path path
    JOIN public.matree parent ON parent.id::text = path.parent_code
    WHERE path.depth < 12 AND NOT parent.id::text = ANY(path.visited)
), direction_nodes AS (
    SELECT DISTINCT node.id::text AS code, nullif(btrim(node.text), '') AS name
    FROM public.matree node
    WHERE node.parent::text IN (
        '0000001842',
        (SELECT parent::text FROM public.matree WHERE id = '0000001842')
    ) OR node.nivel = 1
), location_directions AS (
    SELECT DISTINCT ON (path.location_code)
        path.location_code, path.node_code AS direction_code, direction.name AS direction_name
    FROM location_path path
    JOIN direction_nodes direction ON direction.code = path.node_code
    ORDER BY path.location_code, path.depth
), positions AS (
    SELECT
        p.inst,
        p.ced_tra,
        jsonb_agg(
            jsonb_build_object(
                'position_source_id', p.unique_id::text,
                'position_code', nullif(btrim(p.puesto), ''),
                'position_status', nullif(btrim(p.status), ''),
                'is_primary', p.principal = 1,
                'is_suspended', btrim(p.tipo_mov) IN ('9000035145', 'SUSPENSION'),
                'valid_from', nullif(p.fvigencia::date, DATE '1900-01-01'),
                'valid_until', nullif(p.fcaducid::date, DATE '1900-01-01'),
                'job_code', nullif(btrim(e.cargo), ''),
                'job_title', nullif(btrim(c.nom_car), ''),
                'organizational_unit_code', nullif(btrim(e.id_uel), ''),
                'organizational_unit_name', nullif(btrim(u.text), ''),
                'work_location_code', nullif(btrim(e.ubicacion::text), ''),
                'work_location_name', nullif(btrim(work_location.text), ''),
                'work_location_path', coalesce((
                    SELECT jsonb_agg(jsonb_build_object(
                        'code', path.node_code,
                        'name', path.node_name,
                        'parent_code', path.parent_code
                    ) ORDER BY path.depth DESC)
                    FROM location_path path
                    WHERE path.location_code = e.ubicacion::text
                ), '[]'::jsonb),
                'work_location_direction_code', direction.direction_code,
                'work_location_direction_name', direction.direction_name,
                'first_assignment_date', history.first_assignment_date,
                'first_assignment_position_code', history.first_assignment_position_code
            ) ORDER BY p.principal DESC, p.puesto, p.unique_id
        ) AS positions_json
    FROM current_positions p
    LEFT JOIN public.rhestrucat e ON e.inst = p.inst AND e.id_estruct = p.id_est_pre
    LEFT JOIN public.rhcargos c ON c.cod_carg = e.cargo
        AND (c.inst = e.inst OR nullif(btrim(c.inst), '') IS NULL)
    LEFT JOIN public.matree u ON u.inst = p.inst AND u.id = e.id_uel
    LEFT JOIN public.matree work_location ON work_location.id = e.ubicacion
    LEFT JOIN location_directions direction ON direction.location_code = e.ubicacion::text
    LEFT JOIN LATERAL (
        SELECT h.fvigencia::date AS first_assignment_date, nullif(btrim(h.puesto), '') AS first_assignment_position_code
        FROM public.rhpuestos h
        JOIN public.rhestrucat he ON he.inst = h.inst AND he.id_estruct = h.id_est_pre
        WHERE p.primary_count > 1 AND p.principal = 1
            AND h.inst = p.inst AND h.ced_tra = p.ced_tra AND h.status = 'HI'
            AND he.cargo = e.cargo AND nullif(btrim(e.cargo), '') IS NOT NULL
            AND nullif(h.fvigencia::date, DATE '1900-01-01') <= p.fvigencia::date
            AND nullif(btrim(h.puesto), '') IS NOT NULL
        ORDER BY h.fvigencia::date, h.puesto
        LIMIT 1
    ) history ON true
    GROUP BY p.inst, p.ced_tra
)
SELECT
    btrim(d.inst) AS entity_code,
    d.unique_id::text AS person_source_id,
    nullif(btrim(d.ced_tra), '') AS national_id,
    nullif(concat_ws(' ', nullif(btrim(d.nom_tra), ''), nullif(btrim(d.ape_tra), '')), '') AS name,
    nullif(btrim(d.num_exp), '') AS employee_number,
    nullif(btrim(d.status), '') AS employment_status,
    coalesce(p.positions_json, '[]'::jsonb) AS positions_json,
    nullif(d.f_ing_org::date, DATE '1900-01-01') AS hire_date
FROM public.rhdattra d
LEFT JOIN positions p ON p.inst = d.inst AND p.ced_tra = d.ced_tra
WHERE d.inst = '0000000001';

CREATE VIEW public.autogest_recibos_enc AS
SELECT
    r.unique_id::text AS receipt_source_id,
    n.unique_id::text AS payroll_source_id,
    btrim(n.id_inst) AS entity_code,
    d.unique_id::text AS person_source_id,
    nullif(btrim(r.ced_tra), '') AS national_id,
    nullif(btrim(r.puesto), '') AS position_code,
    btrim(n.ejercicio) AS exercise,
    nullif(btrim(n.num_doc), '') AS document_number,
    nullif(btrim(n.cod_nom), '') AS payroll_code,
    nullif(btrim(t.nombre), '') AS payroll_name,
    nullif(btrim(n.periodo), '') AS period,
    nullif(p.desde::date, DATE '1900-01-01') AS period_start,
    nullif(p.hasta::date, DATE '1900-01-01') AS period_end,
    nullif(n.f_pago::date, DATE '1900-01-01') AS payment_date,
    n.status AS payroll_status,
    items.item_count,
    r.tot_asig AS total_assignments,
    r.tot_dedu AS total_deductions,
    r.tot_rettra AS total_employee_withholdings,
    r.tot_retemp AS total_employer_contributions,
    r.tot_pag AS net_pay,
    nullif(concat_ws(' ', nullif(btrim(d.nom_tra), ''), nullif(btrim(d.ape_tra), '')), '') AS employee_name,
    nullif(btrim(r.cargo), '') AS job_code,
    nullif(btrim(CASE
        WHEN nullif(btrim(r.cargo), '') IS NULL AND r.tipo_tra = '9000000745' THEN academic_category.text
        ELSE job.nom_car
    END), '') AS job_title,
    nullif(btrim(assigned_unit.text), '') AS assigned_unit_name,
    nullif(btrim(work_location.text), '') AS work_location_name,
    nullif(btrim(work_schedule.text), '') AS work_schedule_name,
    nullif(btrim(employment_condition.text), '') AS employment_condition_name,
    nullif(btrim(position.cod_nom), '') AS payroll_group_code,
    nullif(btrim(payroll_group.nombre), '') AS payroll_group_name,
    r.form_pag AS payment_method_code,
    CASE r.form_pag WHEN 1 THEN 'EFECTIVO' WHEN 2 THEN 'CHEQUE' WHEN 3 THEN 'DEPOSITO ELECTRONICO' END
        AS payment_method,
    CASE WHEN length(btrim(r.cta_pag)) = 20
        THEN left(btrim(r.cta_pag), 4) || repeat('*', 12) || right(btrim(r.cta_pag), 4)
    END AS bank_account_masked
FROM public.rhnomina n
JOIN public.rhnomtra r ON r.cod_nom = n.cod_nom AND r.periodo = n.periodo
JOIN public.rhdattra d ON d.inst = n.id_inst AND d.ced_tra = r.ced_tra
LEFT JOIN public.rhnomper p
    ON p.cod_nom = n.cod_nom AND p.periodo = n.periodo AND btrim(p.ejercicio) = btrim(n.ejercicio)
LEFT JOIN public.rhtipnom t ON t.inst = n.id_inst AND t.cod_nom = n.cod_nom
LEFT JOIN public.rhcargos job ON job.cod_carg = r.cargo
    AND (job.inst = n.id_inst OR nullif(btrim(job.inst), '') IS NULL)
LEFT JOIN public.matree academic_category ON academic_category.id = r.cat_acad
LEFT JOIN public.matree assigned_unit ON assigned_unit.inst = n.id_inst AND assigned_unit.id = r.id_uel
LEFT JOIN public.matree work_location ON work_location.inst = n.id_inst AND work_location.id = r.ubicacion
LEFT JOIN public.matree work_schedule ON work_schedule.id = r.tipo_tra2
LEFT JOIN public.matree employment_condition ON employment_condition.id = r.tipo_tra3
LEFT JOIN public.rhpuestos position
    ON position.inst = n.id_inst AND position.puesto = r.puesto AND position.ced_tra = r.ced_tra
LEFT JOIN public.rhtipnom payroll_group ON payroll_group.inst = n.id_inst AND payroll_group.cod_nom = position.cod_nom
CROSS JOIN LATERAL (
    SELECT count(*)::integer AS item_count
    FROM public.rhnomtrac i
    WHERE i.cod_nom = n.cod_nom AND i.periodo = n.periodo AND i.ced_tra = r.ced_tra
        AND i.puesto = r.puesto AND btrim(i.ejercicio) = btrim(n.ejercicio)
) items
WHERE n.id_inst = '0000000001' AND btrim(n.ejercicio) ~ '^20[0-9]{2}$'
    AND btrim(n.ejercicio) >= '2026' AND n.status IN (2, 3);

CREATE VIEW public.autogest_recibos_det AS
SELECT
    i.unique_id::text AS item_source_id,
    r.unique_id::text AS receipt_source_id,
    n.unique_id::text AS payroll_source_id,
    btrim(n.id_inst) AS entity_code,
    d.unique_id::text AS person_source_id,
    nullif(btrim(i.ced_tra), '') AS national_id,
    nullif(btrim(i.puesto), '') AS position_code,
    btrim(n.ejercicio) AS exercise,
    nullif(btrim(n.cod_nom), '') AS payroll_code,
    nullif(btrim(n.periodo), '') AS period,
    n.status AS payroll_status,
    nullif(btrim(i.cod_con), '') AS concept_code,
    nullif(btrim(c.nom_con), '') AS concept_name,
    i.tipo AS concept_type,
    i.asignacion AS assignment_amount,
    i.deduccion AS deduction_amount,
    i.retempresa AS employer_contribution_amount,
    i.rettrabaja AS employee_withholding_amount,
    count(*) OVER (PARTITION BY r.unique_id)::integer AS item_count,
    row_number() OVER (PARTITION BY r.unique_id ORDER BY i.cod_con, i.unique_id)::integer AS item_order
FROM public.rhnomina n
JOIN public.rhnomtra r ON r.cod_nom = n.cod_nom AND r.periodo = n.periodo
JOIN public.rhnomtrac i
    ON i.cod_nom = n.cod_nom AND i.periodo = n.periodo AND i.ced_tra = r.ced_tra
    AND i.puesto = r.puesto AND btrim(i.ejercicio) = btrim(n.ejercicio)
JOIN public.rhdattra d ON d.inst = n.id_inst AND d.ced_tra = r.ced_tra
LEFT JOIN public.rhconcep c ON c.cod_con = i.cod_con
WHERE n.id_inst = '0000000001' AND btrim(n.ejercicio) ~ '^20[0-9]{2}$'
    AND btrim(n.ejercicio) >= '2026' AND n.status IN (2, 3);

CREATE VIEW public.autogest_nominas_estado AS
SELECT
    n.unique_id::text AS payroll_source_id,
    btrim(n.id_inst) AS entity_code,
    btrim(n.ejercicio) AS exercise,
    nullif(btrim(n.cod_nom), '') AS payroll_code,
    nullif(btrim(n.periodo), '') AS period,
    n.status AS payroll_status,
    count(r.unique_id)::integer AS receipt_count
FROM public.rhnomina n
LEFT JOIN public.rhnomtra r ON r.cod_nom = n.cod_nom AND r.periodo = n.periodo
WHERE n.id_inst = '0000000001'
    AND btrim(n.ejercicio) ~ '^20[0-9]{2}$'
    AND btrim(n.ejercicio) >= '2026'
    AND n.status IN (1, 2, 3)
GROUP BY n.unique_id, n.id_inst, n.ejercicio, n.cod_nom, n.periodo, n.status;

-- Replica la consulta de xrhrep_nomina para opción 40, limitada al ente/UAD3
-- de Chacao. Las cifras mensuales siguen siendo las sumas de SIGA por persona
-- y mes; se repiten por nómina/posición actual como en el reporte original.
CREATE MATERIALIZED VIEW public.autogest_arc_report_data AS
WITH salary_config AS (
    SELECT inst, id_uad3, left(btrim(ejercicio), 4) AS tax_year,
        regexp_split_to_array(upper(btrim(conceptos, '; ')), '\s*;\s*') AS remuneration_codes
    FROM public.rhsalinteg
    WHERE inst = '0000000001' AND id_uad3 = '0000001800' AND concep_ley = 4
), tax_codes AS (
    SELECT cod_con FROM public.rhconcep WHERE concep_ley = 4
), report_people AS (
    SELECT n.id_inst, n.id_uad3, left(btrim(n.ejercicio), 4) AS tax_year,
        i.ced_tra, employee.unique_id::text AS person_source_id,
        extract(month FROM n.f_pago)::integer AS payment_month,
        employee.nom_tra AS nom_tra, employee.ape_tra AS ape_tra, employee.rif_tra AS rif_tra,
        nullif(btrim(org.entidad), '') AS withholding_agent_name,
        nullif(btrim(org.ci_rif)::text, '') AS withholding_agent_rif,
        nullif(btrim(org.domicilio), '') AS withholding_agent_address,
        nullif(btrim(org.telf), '') AS withholding_agent_phone,
        nullif(btrim(org.cod_postal), '') AS withholding_agent_postal_code,
        nullif(btrim(org.ciudad), '') AS withholding_agent_city,
        nullif(btrim(state.text), '') AS withholding_agent_state,
        nullif(btrim(signatory.nomb_suscr), '') AS authorized_official_name,
        nullif(btrim(signatory.ced_suscr), '') AS authorized_official_national_id,
        nullif(btrim(signatory.rif_suscr), '') AS authorized_official_rif,
        nullif(btrim(signatory.carg_suscr), '') AS signatory_title,
        nullif(btrim(signatory.decr_suscr), '') AS signatory_authority
    FROM public.rhnomina n
    JOIN public.rhnomtrac i ON i.periodo = n.periodo AND i.cod_nom = n.cod_nom
    JOIN public.rhdattra employee ON employee.inst = n.id_inst AND employee.ced_tra = i.ced_tra
    JOIN public.mainstituc org ON org.codigo = n.id_inst
    JOIN public.matree state ON state.id = org.estado
    JOIN public.rhconfcons signatory ON signatory.id_uad3 = n.id_uad3 AND signatory.tip_doc = 2
    WHERE n.status = 3 AND n.id_inst = '0000000001' AND n.id_uad3 = '0000001800'
        AND left(btrim(n.ejercicio), 4) ~ '^20[0-9]{2}$'
        AND left(btrim(n.ejercicio), 4) >= '2025'
    GROUP BY n.id_inst, n.id_uad3, left(btrim(n.ejercicio), 4), i.ced_tra, employee.unique_id,
        extract(month FROM n.f_pago), employee.nom_tra, employee.ape_tra, employee.rif_tra,
        org.entidad, org.ci_rif, org.domicilio, org.telf, org.cod_postal, org.ciudad, state.text,
        signatory.nomb_suscr, signatory.ced_suscr, signatory.rif_suscr, signatory.carg_suscr, signatory.decr_suscr
), current_positions AS (
    SELECT p.unique_id::text AS position_source_id, p.ced_tra, btrim(p.cod_nom) AS payroll_code,
        nullif(btrim(payroll.nombre)::text, '') AS payroll_name,
        nullif(btrim(execution_unit.text)::text, '') AS execution_unit_name,
        nullif(btrim(budget_line.codigo)::text, '') AS distribution_code,
        nullif(btrim(work_location.text)::text, '') AS work_location_name,
        nullif(btrim(structure.id_dp)::text, '') AS id_dp,
        nullif(btrim(structure.id_uel)::text, '') AS id_uel,
        nullif(btrim(execution_level.id_ue)::text, '') AS id_ue
    FROM public.rhpuestos p
    JOIN public.rhestrucat structure ON structure.id_estruct = p.id_est_pre
    JOIN public.matree execution_unit ON execution_unit.id = structure.id_uel
    JOIN public.matree budget_line ON budget_line.id = structure.id_dp
    JOIN public.matree execution_level ON execution_level.id = budget_line.parent
    JOIN public.matree work_location ON work_location.id = structure.ubicacion
    JOIN public.rhtipnom payroll ON payroll.cod_nom = p.cod_nom
    WHERE p.status IN ('AC', 'CT', 'JU', 'PE') AND p.tipo_mov <> '9000035788'
        AND p.id_uad3 = '0000001800'
), monthly_financial AS (
    SELECT n.id_inst, n.id_uad3, left(btrim(n.ejercicio), 4) AS tax_year,
        item.ced_tra, extract(month FROM n.f_pago)::integer AS payment_month,
        round(sum(item.asignacion) FILTER (
            WHERE item.cod_con = ANY(config.remuneration_codes)
        )::numeric, 2) AS listed_remuneration,
        coalesce(round(sum(item.deduccion) FILTER (
            WHERE tax.cod_con IS NOT NULL
        )::numeric, 2), 0) AS income_tax_withheld,
        coalesce(
            array_agg(DISTINCT item.cantidad ORDER BY item.cantidad)
                FILTER (WHERE tax.cod_con IS NOT NULL),
            ARRAY[0::double precision]
        ) AS withholding_rates
    FROM public.rhnomina n
    JOIN public.rhnomtrac item ON item.periodo = n.periodo AND item.cod_nom = n.cod_nom
    JOIN salary_config config ON config.inst = n.id_inst AND config.id_uad3 = n.id_uad3
        AND config.tax_year = left(btrim(n.ejercicio), 4)
    LEFT JOIN tax_codes tax ON tax.cod_con = item.cod_con
    WHERE n.status = 3 AND n.id_inst = '0000000001' AND n.id_uad3 = '0000001800'
        AND left(btrim(n.ejercicio), 4) >= '2025'
    GROUP BY n.id_inst, n.id_uad3, left(btrim(n.ejercicio), 4),
        item.ced_tra, extract(month FROM n.f_pago)
    HAVING bool_or(item.cod_con = ANY(config.remuneration_codes))
), report_rows AS (
    SELECT
        btrim(person.id_inst) AS entity_code,
        btrim(person.id_uad3)::text AS administrative_unit_code,
        person.tax_year,
        person.tax_year AS source_exercise,
        btrim(person.ced_tra)::text AS national_id,
        person.person_source_id,
        concat_ws(' ', nullif(btrim(person.nom_tra), ''), nullif(btrim(person.ape_tra), '')) AS beneficiary_name,
        nullif(btrim(person.rif_tra), '') AS beneficiary_rif,
        position.payroll_code::text AS payroll_code,
        position.payroll_name,
        person.payment_month,
        (ARRAY['ENE','FEB','MAR','ABR','MAY','JUN','JUL','AGO','SEP','OCT','NOV','DIC'])[person.payment_month] AS month_name,
        coalesce(financial.listed_remuneration, 0)::numeric(16,2) AS listed_remuneration,
        coalesce(financial.income_tax_withheld, 0)::numeric(16,2) AS income_tax_withheld,
        coalesce(rate.quantity, 0)::numeric(16,2) AS withholding_rate_or_quantity,
        person.withholding_agent_name, person.withholding_agent_rif,
        person.withholding_agent_address, person.withholding_agent_phone, person.withholding_agent_city,
        person.withholding_agent_postal_code, person.withholding_agent_state,
        person.authorized_official_name, person.authorized_official_national_id,
        person.authorized_official_rif, person.signatory_title, person.signatory_authority,
        position.position_source_id, coalesce(position.execution_unit_name, 'EGRESADO')::text AS execution_unit_name,
        coalesce(position.distribution_code, 'EGRESADO')::text AS distribution_code,
        position.work_location_name, position.id_dp, position.id_uel, position.id_ue
    FROM report_people person
    JOIN monthly_financial financial ON financial.id_inst = person.id_inst
        AND financial.id_uad3 = person.id_uad3 AND financial.tax_year = person.tax_year
        AND financial.ced_tra = person.ced_tra AND financial.payment_month = person.payment_month
    LEFT JOIN LATERAL unnest(financial.withholding_rates) AS rate(quantity) ON true
    LEFT JOIN current_positions position ON position.ced_tra = person.ced_tra
), keyed_rows AS (
    SELECT report_rows.*,
        concat(tax_year, ':', coalesce(payroll_code, ''), ':', btrim(national_id)) AS source_document_key
    FROM report_rows
)
SELECT
    source_document_key, entity_code, administrative_unit_code, tax_year, source_exercise,
    national_id, person_source_id, beneficiary_name, beneficiary_rif, payroll_code, payroll_name,
    payment_month, month_name, withholding_agent_name, withholding_agent_rif,
    withholding_agent_address, withholding_agent_phone, withholding_agent_city,
    withholding_agent_postal_code, withholding_agent_state, authorized_official_name,
    authorized_official_national_id, authorized_official_rif, signatory_title, signatory_authority,
    position_source_id, execution_unit_name, distribution_code, work_location_name, id_dp, id_uel, id_ue,
    row_number() OVER (
        PARTITION BY source_document_key
        ORDER BY payment_month, position_source_id NULLS LAST, withholding_rate_or_quantity
    )::integer AS source_row_order,
    listed_remuneration, income_tax_withheld, withholding_rate_or_quantity,
    sum(listed_remuneration) OVER (PARTITION BY source_document_key)::numeric(16,2) AS annual_listed_remuneration,
    sum(income_tax_withheld) OVER (PARTITION BY source_document_key)::numeric(16,2) AS annual_income_tax_withheld
FROM keyed_rows;

CREATE UNIQUE INDEX autogest_arc_report_data_order_idx
    ON public.autogest_arc_report_data (source_document_key COLLATE "C", source_row_order);

CREATE VIEW public.autogest_arc_report AS
SELECT
    source_document_key, entity_code, administrative_unit_code, tax_year, source_exercise,
    national_id, person_source_id, beneficiary_name, beneficiary_rif, payroll_code, payroll_name,
    payment_month, month_name, withholding_agent_name, withholding_agent_rif,
    withholding_agent_address, withholding_agent_phone, withholding_agent_city,
    withholding_agent_postal_code, withholding_agent_state, authorized_official_name,
    authorized_official_national_id, authorized_official_rif, signatory_title, signatory_authority,
    position_source_id, execution_unit_name, distribution_code, work_location_name, id_dp, id_uel, id_ue,
    source_row_order, listed_remuneration, income_tax_withheld, withholding_rate_or_quantity,
    annual_listed_remuneration, annual_income_tax_withheld
FROM public.autogest_arc_report_data;

COMMENT ON VIEW public.autogest_empleados IS 'Candidato Autogest Chacao: fichas SIGA con puestos laborales vigentes; sin sueldo de ficha.';
COMMENT ON MATERIALIZED VIEW public.autogest_arc_report_data IS
    'Snapshot de opción 40. Ejecutar REFRESH MATERIALIZED VIEW después de cada importación de nómina en SIGA.';

GRANT CONNECT ON DATABASE :"siga_target_database" TO autogest_siga_reader;
GRANT USAGE ON SCHEMA public TO autogest_siga_reader;
GRANT SELECT ON public.autogest_empleados, public.autogest_recibos_enc, public.autogest_recibos_det, public.autogest_nominas_estado,
    public.autogest_arc_report
TO autogest_siga_reader;
ALTER ROLE autogest_siga_reader IN DATABASE :"siga_target_database" SET default_transaction_read_only = on;

DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM pg_roles r
        WHERE r.rolname = 'autogest_siga_reader'
            AND (NOT r.rolcanlogin OR r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication
                OR r.rolbypassrls OR EXISTS (SELECT 1 FROM pg_auth_members m WHERE m.member = r.oid))
    ) OR EXISTS (
        SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname NOT IN ('pg_catalog', 'information_schema', 'pg_toast')
            AND n.nspname NOT LIKE 'pg_temp_%' AND n.nspname NOT LIKE 'pg_toast_temp_%'
            AND c.relkind IN ('r', 'p', 'v', 'm', 'f')
            AND (
                has_table_privilege('autogest_siga_reader', c.oid, 'INSERT,UPDATE,DELETE,TRUNCATE,REFERENCES,TRIGGER')
                OR has_any_column_privilege('autogest_siga_reader', c.oid, 'INSERT,UPDATE,REFERENCES')
                OR (has_any_column_privilege('autogest_siga_reader', c.oid, 'SELECT')
                    AND NOT (n.nspname = 'public' AND c.relname IN (
                        'autogest_empleados', 'autogest_recibos_enc', 'autogest_recibos_det', 'autogest_nominas_estado',
                        'autogest_arc_report'
                    )))
            )
    ) OR EXISTS (
        SELECT 1 FROM pg_namespace n WHERE has_schema_privilege('autogest_siga_reader', n.oid, 'CREATE')
    ) OR has_database_privilege('autogest_siga_reader', current_database(), 'CREATE')
    THEN
        RAISE EXCEPTION 'autogest_siga_reader tiene privilegios ajenos a la extracción de SIGA';
    END IF;
END
$$;

SET LOCAL ROLE autogest_siga_reader;
SELECT 1 FROM public.autogest_empleados LIMIT 0;
SELECT 1 FROM public.autogest_recibos_enc LIMIT 0;
SELECT 1 FROM public.autogest_recibos_det LIMIT 0;
SELECT 1 FROM public.autogest_nominas_estado LIMIT 0;
SELECT 1 FROM public.autogest_arc_report LIMIT 0;
RESET ROLE;

COMMIT;
