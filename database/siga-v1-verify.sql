-- Ejecutar con el servicio del DBA. Solo emite recuentos agregados.
\set ON_ERROR_STOP on

BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL statement_timeout = '10min';

DO $$
DECLARE
    result record;
BEGIN
    WITH employees AS MATERIALIZED (
        SELECT * FROM public.autogest_empleados
    ), receipts AS MATERIALIZED (
        SELECT * FROM public.autogest_recibos_enc
    ), details AS MATERIALIZED (
        SELECT * FROM public.autogest_recibos_det
    ), payroll_runs AS MATERIALIZED (
        SELECT * FROM public.autogest_nominas_estado
    ), arc_report AS MATERIALIZED (
        SELECT * FROM public.autogest_arc_report
    ), source_employees AS MATERIALIZED (
        SELECT unique_id::text AS person_source_id, nullif(btrim(ced_tra), '') AS national_id,
            nullif(f_ing_org::date, DATE '1900-01-01') AS hire_date
        FROM public.rhdattra
        WHERE inst = '0000000001'
    ), source_receipts AS MATERIALIZED (
        SELECT r.unique_id::text AS receipt_source_id, n.unique_id::text AS payroll_source_id,
            e.unique_id::text AS person_source_id, nullif(btrim(r.ced_tra), '') AS national_id,
            n.cod_nom, n.periodo, n.ejercicio, r.ced_tra, r.puesto, n.status,
            nullif(p.desde::date, DATE '1900-01-01') AS period_start,
            nullif(p.hasta::date, DATE '1900-01-01') AS period_end,
            nullif(n.f_pago::date, DATE '1900-01-01') AS payment_date,
            r.tot_asig, r.tot_dedu, r.tot_rettra, r.tot_retemp, r.tot_pag
        FROM public.rhnomina n
        JOIN public.rhnomtra r USING (cod_nom, periodo)
        JOIN public.rhdattra e ON e.inst = n.id_inst AND e.ced_tra = r.ced_tra
        LEFT JOIN public.rhnomper p
            ON p.cod_nom = n.cod_nom AND p.periodo = n.periodo AND btrim(p.ejercicio) = btrim(n.ejercicio)
        WHERE n.id_inst = '0000000001' AND n.status IN (2, 3)
            AND btrim(n.ejercicio) ~ '^20[0-9]{2}$' AND btrim(n.ejercicio) >= '2026'
    ), source_details AS (
        SELECT i.unique_id::text AS item_source_id, s.receipt_source_id, s.payroll_source_id, s.person_source_id,
            s.national_id, s.puesto, s.ejercicio, s.cod_nom, s.periodo, s.status,
            nullif(btrim(i.cod_con), '') AS concept_code, i.tipo,
            i.asignacion, i.deduccion, i.rettrabaja, i.retempresa
        FROM source_receipts s
        JOIN public.rhnomtrac i ON i.cod_nom = s.cod_nom AND i.periodo = s.periodo AND i.ced_tra = s.ced_tra
            AND i.puesto = s.puesto AND btrim(i.ejercicio) = btrim(s.ejercicio)
    ), detail_counts AS (
        SELECT receipt_source_id, count(*) AS item_count
        FROM details
        GROUP BY receipt_source_id
      ), expected_views(view_name) AS (
          VALUES ('public.autogest_empleados'), ('public.autogest_recibos_enc'), ('public.autogest_recibos_det'),
               ('public.autogest_nominas_estado'), ('public.autogest_arc_report')
      )
    SELECT
        (SELECT count(*) FROM employees) AS employees,
        (SELECT count(*) FROM receipts) AS receipts,
        (SELECT count(*) FROM details) AS details,
        (SELECT count(*) FROM payroll_runs) AS payroll_runs,
        (SELECT count(*) FROM arc_report) AS arc_report_rows,
        (SELECT CASE WHEN EXISTS (
            SELECT 1 FROM pg_matviews
            WHERE schemaname = 'public' AND matviewname = 'autogest_arc_report_data' AND ispopulated
        ) AND EXISTS (
            SELECT 1 FROM pg_index i
            JOIN pg_class c ON c.oid = i.indexrelid
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = 'public' AND c.relname = 'autogest_arc_report_data_order_idx'
                AND i.indisunique
        ) THEN 0 ELSE 1 END) AS arc_snapshot_invalid,
        (SELECT count(*) - least(count(DISTINCT person_source_id), count(DISTINCT national_id)) FROM employees) +
        (SELECT count(*) - count(DISTINCT receipt_source_id) FROM receipts) +
        (SELECT count(*) - count(DISTINCT item_source_id) FROM details) +
        (SELECT count(*) - count(DISTINCT payroll_source_id) FROM payroll_runs) AS invalid_keys,
        (SELECT count(*) - count(DISTINCT (source_document_key, source_row_order)) FROM arc_report) AS invalid_arc_rows,
        (SELECT count(*) FROM employees e FULL JOIN source_employees s USING (person_source_id)
         WHERE e.person_source_id IS NULL OR s.person_source_id IS NULL
            OR e.entity_code IS DISTINCT FROM '0000000001' OR e.national_id IS DISTINCT FROM s.national_id
            OR e.hire_date IS DISTINCT FROM s.hire_date
            OR jsonb_typeof(e.positions_json) IS DISTINCT FROM 'array') AS employee_differences,
        (SELECT count(*) FROM receipts r FULL JOIN source_receipts s USING (receipt_source_id)
         WHERE r.receipt_source_id IS NULL OR s.receipt_source_id IS NULL
            OR r.entity_code IS DISTINCT FROM '0000000001'
            OR (r.payroll_source_id, r.person_source_id, r.national_id, r.position_code, r.exercise,
                r.payroll_code, r.period, r.payroll_status, r.period_start, r.period_end, r.payment_date,
                r.total_assignments, r.total_deductions, r.total_employee_withholdings, r.total_employer_contributions, r.net_pay)
            IS DISTINCT FROM (s.payroll_source_id, s.person_source_id, s.national_id, nullif(btrim(s.puesto), ''),
                btrim(s.ejercicio), nullif(btrim(s.cod_nom), ''), nullif(btrim(s.periodo), ''), s.status,
                s.period_start, s.period_end, s.payment_date, s.tot_asig, s.tot_dedu, s.tot_rettra, s.tot_retemp, s.tot_pag)
            OR (r.bank_account_masked IS NOT NULL AND r.bank_account_masked !~ '^.{4}[*]{12}.{4}$')) AS receipt_differences,
        (SELECT count(*) FROM details d FULL JOIN source_details s USING (item_source_id)
         WHERE d.item_source_id IS NULL OR s.item_source_id IS NULL
            OR d.entity_code IS DISTINCT FROM '0000000001'
            OR (d.receipt_source_id, d.payroll_source_id, d.person_source_id, d.national_id, d.position_code, d.exercise,
                d.payroll_code, d.period, d.payroll_status, d.concept_code, d.concept_type, d.assignment_amount,
                d.deduction_amount, d.employee_withholding_amount, d.employer_contribution_amount)
            IS DISTINCT FROM (s.receipt_source_id, s.payroll_source_id, s.person_source_id, s.national_id,
                nullif(btrim(s.puesto), ''), btrim(s.ejercicio), nullif(btrim(s.cod_nom), ''), nullif(btrim(s.periodo), ''),
                s.status, s.concept_code, s.tipo, s.asignacion, s.deduccion, s.rettrabaja, s.retempresa)) AS detail_differences,
        (SELECT count(*) FROM receipts r FULL JOIN detail_counts d USING (receipt_source_id)
         WHERE r.receipt_source_id IS NULL OR r.item_count IS DISTINCT FROM coalesce(d.item_count, 0)) AS item_count_differences,
        (SELECT count(*) FROM arc_report r LEFT JOIN employees e
            ON (e.entity_code, e.person_source_id) = (r.entity_code, r.person_source_id)
         WHERE e.person_source_id IS NULL OR r.entity_code IS DISTINCT FROM '0000000001'
              OR r.administrative_unit_code IS DISTINCT FROM '0000001800'
              OR r.tax_year !~ '^20[0-9]{2}$' OR r.tax_year < '2025'
              OR r.source_exercise !~ '^20[0-9]{2}$'
              OR r.national_id IS NULL OR r.source_document_key IS NULL OR r.source_row_order < 1
              OR r.source_exercise IS DISTINCT FROM r.tax_year
              OR r.source_document_key IS DISTINCT FROM concat(r.tax_year, ':', coalesce(r.payroll_code, ''), ':', btrim(r.national_id))
              OR r.payment_month IS NULL OR r.payment_month NOT BETWEEN 1 AND 12
              OR r.listed_remuneration IS NULL OR r.income_tax_withheld IS NULL
              OR r.annual_listed_remuneration IS NULL OR r.annual_income_tax_withheld IS NULL
         ) AS invalid_arc_report_rows,
        (SELECT count(*) FROM (
            SELECT source_document_key
            FROM arc_report
            GROUP BY source_document_key
            HAVING max(annual_listed_remuneration) IS DISTINCT FROM sum(listed_remuneration)
                OR max(annual_income_tax_withheld) IS DISTINCT FROM sum(income_tax_withheld)
        ) totals) AS arc_total_differences,
        (SELECT count(*) FROM payroll_runs
         WHERE entity_code IS DISTINCT FROM '0000000001' OR exercise !~ '^20[0-9]{2}$'
             OR exercise < '2026' OR payroll_status NOT IN (1, 2, 3) OR receipt_count < 0) AS invalid_payroll_runs,
        (SELECT count(*) FROM expected_views
         WHERE to_regclass(view_name) IS NULL
             OR NOT has_table_privilege('autogest_siga_reader', to_regclass(view_name), 'SELECT')) AS missing_grants,
        (SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
         WHERE n.nspname NOT IN ('pg_catalog', 'information_schema', 'pg_toast')
            AND n.nspname NOT LIKE 'pg_temp_%' AND n.nspname NOT LIKE 'pg_toast_temp_%'
            AND c.relkind IN ('r', 'p', 'v', 'm', 'f')
            AND (
                has_table_privilege('autogest_siga_reader', c.oid, 'INSERT,UPDATE,DELETE,TRUNCATE')
                OR has_any_column_privilege('autogest_siga_reader', c.oid, 'INSERT,UPDATE')
                OR (has_any_column_privilege('autogest_siga_reader', c.oid, 'SELECT')
                    AND NOT EXISTS (
                        SELECT FROM expected_views v WHERE to_regclass(v.view_name) = c.oid
                    ))
            )) AS excess_grants
    INTO result;

    RAISE NOTICE 'Filas: % fichas, % recibos, % conceptos y % filas AR-C opción 40',
        result.employees, result.receipts, result.details, result.arc_report_rows;

    IF result.invalid_keys + result.employee_differences + result.receipt_differences + result.detail_differences
        + result.item_count_differences + result.invalid_payroll_runs + result.invalid_arc_rows
        + result.invalid_arc_report_rows + result.arc_total_differences + result.arc_snapshot_invalid
        + result.missing_grants
        + result.excess_grants > 0
    THEN
        RAISE EXCEPTION 'Falló la verificación SIGA v1: %', to_jsonb(result);
    END IF;

    RAISE NOTICE 'SIGA v1: alcance, claves, fecha de ingreso, importes, conciliación y permisos verificados';
END
$$;

COMMIT;
