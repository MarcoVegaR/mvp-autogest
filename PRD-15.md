# PRD-15 — Autogestión de Personal, Recibos y Constancias

- **Estado:** Borrador para revisión del equipo
- **Tipo:** Producto de negocio sobre el boilerplate MVP Autogest
- **Fuente de datos laboral:** SIGA, mediante vistas de solo lectura
- **Alcance inicial:** Alcaldía del Municipio Chacao

El contrato de datos SIGA v1 está en [PRD-15.01](PRD-15-01.md). El diagnóstico de la demo y sus conteos de este borrador son históricos; el alcance y la evidencia vigente de extracción se consultan en ese contrato.

## 1. Problema y diagnóstico

### 1.1 Problema

El portal necesita permitir que las personas consulten sus recibos de nómina y obtengan constancias de trabajo, mientras que Administración y Recursos Humanos necesitan gestionar el acceso, consultar el directorio laboral y atender consultas de recibos.

La identidad de las personas y sus datos laborales viven en SIGA; las cuentas de acceso viven en Autogest. Hoy no hay una interfaz clara que conecte ambos registros, visualice el padrón sincronizado o permita a RR. HH. consultar recibos de cualquier empleado. Sin esa separación, el portal puede terminar asociando una cuenta a la ficha incorrecta, exponiendo recibos ajenos o manteniendo acceso de personas cuyo vínculo laboral cambió.

La información de nómina también requiere controles de publicación. Un recibo puede estar en estado no autorizado, tener detalle incompleto, discrepar en sus totales o no tener una ficha laboral actual coincidente. Importar un registro no debe equivaler a publicarlo.

### 1.2 Contexto y aprendizaje de la demo

Una demo local permitió validar el flujo técnico de lectura de las vistas SIGA, importación idempotente, consulta de recibos propios, retención de documentos inconsistentes y presentación imprimible de una constancia.

La demo utilizó datos locales y controles temporales. No constituye por sí sola una autorización de producción ni una especificación oficial de estados laborales, firmantes o validez legal.

Hallazgos relevantes:

1. La integración debe distinguir **persona/empleado**, **cuenta de usuario** y **vínculo de acceso**.
2. El estado laboral de SIGA no es lo mismo que `users.is_active` ni que el permiso de acceso al portal.
3. La importación puede contener fichas sin cuenta y recibos que requieren revisión.
4. Las vistas actuales identifican unidad organizativa, pero no confirman quién es el director o directora vigente de RR. HH.
5. Los códigos de puesto recibidos no necesariamente son descripciones legibles del cargo.
6. El período fuente puede llegar como código (`202604`); la interfaz debe presentar un nombre de mes amigable.
7. El JSON de puestos requiere un contrato inequívoco y consistente para evitar errores de presentación.

### 1.3 Hallazgo de cobertura del padrón y nómina

En el cruce de la copia local de SIGA se identificaron **1.234** fichas con estatus `AC` o `CT`: 847 `AC` y 387 `CT`. Dentro de la ventana de recibos entregada por la vista actual (ejercicios desde 2026), **1.211** tienen al menos un recibo asociado y 23 no tienen ninguno (13 `AC`, 10 `CT`).

La revisión de las 23 cédulas directamente en las tablas fuente `rhnomina`/`rhnomtra`, para la institución consultada, encontró:

- **13 personas con recibos históricos anteriores a 2026**, pero ninguno desde 2026 en la vista de nómina utilizada por la demo.
- **10 personas sin filas de recibo encontradas** en esas tablas para sus cédulas.

Por tanto, “estatus activo” en la vista de empleados no garantiza que exista nómina reciente. El padrón funcional solicitado para la gestión del portal no es todo el padrón de empleados: es el conjunto de personas que cumplen **estatus laboral habilitante confirmado y recibo asociado dentro de la ventana de nómina vigente para el portal**. Los recibos históricos y registros excluidos no deben borrarse; deben quedar fuera del directorio operativo o como incidencias de cobertura, según permisos.

Este análisis no demuestra que las 13 personas con registros históricos sigan trabajando actualmente ni explica por sí solo por qué las 10 restantes aparecen `AC`/`CT`. Requiere validación de RR. HH. contra SIGA antes de revocar cuentas o corregir estados.

### 1.4 Principios de producto

1. **SIGA es la fuente laboral**; Autogest consume sus datos sin modificarlos.
2. **Tener una ficha no crea automáticamente una cuenta.** La cuenta y su vínculo deben gestionarse explícitamente.
3. **Importar no publica.** Solo se muestran recibos que superen las reglas de estado, integridad e identidad.
4. **Revocar acceso no borra el historial.** Un cambio laboral detectado genera un movimiento para revisión; una persona autorizada decide si conserva o revoca el acceso.
5. **Autorización siempre server-side.** El frontend no decide quién puede consultar recibos.
6. **Los documentos verificables deben ser comprobables.** Un QR visual sin una emisión registrada y una validación de integridad no es suficiente.
7. Las reglas derivadas de códigos SIGA deben validarse con RR. HH. antes de considerarse definitivas.

### 1.5 Qué no es este PRD

Este PRD no propone:

1. Reemplazar SIGA ni escribir en sus tablas.
2. Alterar o recalcular la nómina oficial.
3. Crear automáticamente cuentas de usuario para cada ficha importada.
4. Eliminar usuarios, fichas o recibos históricos cuando cambie un estado laboral.
5. Emitir constancias oficiales hasta que la organización valide contenido, firmante y mecanismo de verificación.
6. Exponer recibos en staging o producción como efecto de la demo local.
7. Introducir una dependencia de PDF sin necesidad demostrada; la primera experiencia puede usar una vista imprimible del navegador.

## 2. Objetivos

### 2.1 Objetivo principal

Ofrecer un portal seguro donde las personas con vínculo y acceso vigentes puedan consultar sus propios recibos y solicitar/imprimir constancias, mientras Administración y RR. HH. pueden gestionar vínculos, revisar el padrón sincronizado y consultar recibos con permisos y trazabilidad adecuados.

### 2.2 Objetivos específicos

1. Hacer visible el padrón operativo del portal: personas con estatus laboral habilitante y recibos asociados a la ventana vigente.
2. Vincular de manera explícita una cuenta existente con una ficha laboral inequívoca.
3. Detectar nuevas fichas y cambios de estado durante la sincronización.
4. Alertar a RR. HH. sobre cambios laborales que puedan requerir revisión de acceso, conservando cuenta, vínculo e historial hasta que una persona autorizada decida.
5. Permitir a RR. HH. consultar recibos de cualquier empleado autorizado para esa función.
6. Mantener el acceso del trabajador limitado a sus propios recibos.
7. Mostrar períodos en español, por mes y año.
8. Generar una constancia con información laboral vigente, firmante institucional y verificación de integridad, una vez aprobadas las fuentes y reglas.

## 3. Alcance

### 3.1 Incluido en el MVP objetivo

1. Directorio operativo de empleados construido desde datos de SIGA, limitado a personas con estatus laboral habilitante confirmado y al menos un recibo asociado dentro de la ventana vigente del portal.
2. Búsqueda y detalle de ficha laboral, con estado de sincronización y estado del vínculo a una cuenta.
3. Integración del módulo de empleados con el generador de stubs CRUD existente, reutilizando sus convenciones y componentes.
4. Administración explícita de la relación entre usuario y ficha laboral.
5. Sincronización idempotente y de solo lectura desde SIGA.
6. Detección de fichas nuevas, cambios y candidatos a egreso/revocación de acceso.
7. Reglas de publicación de recibos y retención por inconsistencias.
8. Conteo y reporte de fichas activas sin recibos de la ventana vigente, sin incorporarlas automáticamente al directorio operativo ni revocarles una cuenta solo por esa ausencia.
9. Portal de recibos propios con filtros legibles por año y mes.
10. Consulta transversal de recibos por usuarios autorizados de RR. HH.
11. Constancia imprimible con datos laborales confirmados, datos de firmante y código/QR de verificación.
12. Auditoría de cambios de vínculo, sincronizaciones, revocaciones, consultas transversales y emisiones/verificaciones de constancias.
13. Pruebas de autorización, titularidad, sincronización, retención y verificación de documentos.

### 3.2 Fuera del alcance inicial

1. Escritura de datos laborales o de nómina en SIGA.
2. Creación automática de cuentas al importar personas.
3. Edición manual de cédula, fecha de ingreso, estado laboral, salario o recibos importados.
4. Reglas finales de estados SIGA aún no confirmadas por RR. HH.
5. Firma electrónica cualificada, certificado digital institucional o sustitución de la firma oficial.
6. Generación de constancias para personas sin acceso vigente, salvo que RR. HH. apruebe un flujo administrativo específico.
7. Aprobación administrativa de cada recibo individual cuando SIGA ya sea autoridad de su estado; las excepciones de calidad sí deben quedar retenidas.
8. Automatización del scheduler hasta acordar operación, frecuencia, alertas y recuperación ante fallos.
9. Carga del padrón por CSV/correo u otras fuentes no SIGA.
10. Aplicación en staging/producción sin credenciales de solo lectura y autorización operativa correspondientes.

### 3.3 Decisión provisional sobre la ejecución de sincronizaciones

Para el primer MVP estable se propone que una persona autorizada inicie la sincronización manualmente desde una acción explícita, con resumen del resultado y errores. La detección y actualización de registros se automatizan dentro de esa ejecución.

La frecuencia programada queda como una decisión posterior, salvo que el equipo confirme que es requisito de la primera entrega.

### 3.4 Decisiones ya acordadas

1. RR. HH. autorizado puede consultar recibos de cualquier empleado.
2. El trabajador solo puede consultar recibos de su propia ficha vinculada.
3. El egreso detectado al sincronizar se registra como movimiento para RR. HH. La consulta propia sigue habilitada hasta una decisión manual de acceso; se conservan cuenta, ficha e historial.
4. El listado y los filtros muestran el período como mes y año en español (ejemplo: **Abril de 2026**), manteniendo el código fuente internamente.
5. La identidad del firmante de la constancia debe obtenerse de SIGA o de una fuente institucional estructuralmente vinculada a SIGA.
6. Pensionados/jubilados podrían tener acceso si su estatus vigente lo permite; no se los debe tratar automáticamente como egresados.
7. La condición «egresado» significa que la persona ya no trabaja y no mantiene vínculo, pero el código SIGA que representa esa situación debe confirmarse.
8. Para gestión operativa del portal, el padrón acordado no debe incluir fichas sin recibos en la ventana actual: con la extracción analizada son 1.211 personas; 23 fichas `AC`/`CT` quedan fuera de ese conjunto operativo y se reportan como incidencias.
9. La ausencia de recibos en la ventana actual no es prueba de egreso. Ningún cambio de SIGA desactiva cuentas, cambia roles ni revoca accesos automáticamente.

## 4. Usuarios y permisos

### 4.1 Administración del sistema

`super-admin` recibe todos los permisos definidos del sistema, incluidos los de consulta transversal de nómina. Los demás roles administrativos necesitan el permiso de nómina correspondiente. Los datos fuente de empleados siguen siendo de solo lectura.

### 4.2 Talento Humano

Con permisos explícitos, puede:

- consultar el directorio laboral;
- ver el estado de sincronización y de vínculo;
- vincular o desvincular una cuenta de una ficha, sujeto a controles y auditoría;
- consultar recibos, constancias ya emitidas y AR-C de las fichas incorporadas;
- tramitar nuevas constancias si además tiene el permiso de emisión y se cumplen las reglas del documento.

El rol Talento Humano recibe consulta transversal, separada del permiso de consulta propia. Las acciones sobre vínculos, accesos y emisiones requieren permisos adicionales según [PRD-15.02](PRD-15-02.md#roles-y-alcance).

### 4.3 Consulta propia

Empleado fijo, contratado, pensionado y jubilado son perfiles distintos. Con cuenta activa, vínculo habilitado y el permiso del perfil para cada acción, una persona puede:

- consultar y filtrar sus propios recibos autorizados;
- abrir el detalle de sus recibos;
- consultar su AR-C disponible;
- obtener su constancia si tiene permiso de emisión y el documento cumple las reglas aplicables.

No puede elegir otra ficha, consultar recibos de terceros ni alterar datos fuente.

### 4.4 Identidades desacopladas

El modelo conceptual mantiene separados:

- **Empleado:** ficha de SIGA y atributos laborales fuente.
- **Usuario:** credencial de Autogest.
- **Vínculo:** asociación explícita entre ambos.
- **Acceso al módulo:** autorización revocable e independiente de la cuenta global.

Una ficha puede no tener usuario; una cuenta puede existir sin ficha vinculada. La interfaz debe hacer visibles esos casos sin crear asociaciones por coincidencia de nombre.

## 5. Requerimientos funcionales

### 5.1 Directorio y gestión de empleados

1. El directorio operativo debe mostrar únicamente fichas que cumplen simultáneamente: estatus laboral habilitante confirmado por RR. HH. y al menos un recibo asociado dentro de la ventana de nómina configurada para el portal.
2. Debe mostrar, como mínimo, fuente/fecha de última sincronización, estado laboral fuente, estado del vínculo y acceso al módulo.
3. El detalle debe distinguir datos fuente de SIGA de datos locales de acceso.
4. Las columnas laborales fuente son de solo lectura. No se editarán desde el scaffold CRUD.
5. Las acciones locales permitidas —vincular, desvincular, bloquear o revisar— deben usar permisos y registrar auditoría.
6. La generación del módulo mediante stubs debe producir páginas y contratos acordes al modo de solo lectura para los datos fuente; no debe generar accidentalmente edición/borrado destructivo de empleados importados.
7. Los estados ambiguos o las identidades duplicadas deben quedar señalados para revisión; no se debe elegir una ficha silenciosamente.
8. Las fichas fuera del directorio operativo no se eliminan de la copia técnica ni de los registros históricos. El sistema debe exponer a usuarios autorizados un resumen de exclusiones por motivo: estatus no habilitante, ausencia de recibos en ventana, identidad ambigua u otra falla de calidad.
9. RR. HH. con el permiso correspondiente puede consultar recibos de personas incorporadas a Autogest, incluido su historial aunque la cuenta del titular esté desactivada. La incorporación de un egresado sin ficha local previa se define en PRD-15.02.

### 5.2 Gestión de cuenta y vínculo

1. Al crear una cuenta, Administración/RR. HH. puede seleccionar una ficha laboral existente y confirmada.
2. La selección debe identificar a la persona mediante cédula/número de empleado y nombre, no solo por nombre.
3. Debe impedirse asociar una ficha a más de una cuenta y una cuenta a más de una ficha, salvo decisión explícita futura.
4. Si no hay una coincidencia inequívoca, la cuenta puede quedar sin vínculo; no se habilita acceso de recibos.
5. La desvinculación o reasignación debe requerir permiso, confirmación y evento de auditoría.
6. Crear o editar una cuenta no altera la identidad ni el estado laboral fuente.

### 5.3 Sincronización con SIGA

1. La conexión usa una cuenta técnica de solo lectura sobre vistas aprobadas.
2. La sincronización debe operar sobre una extracción consistente y repetible.
3. Debe ser idempotente: repetir una misma extracción no crea duplicados ni cambia asociaciones locales válidas.
4. Debe detectar:
   - fichas nuevas;
   - cambios de nombre, unidad, fecha u otros atributos fuente;
   - cambios de estado laboral;
   - fichas ausentes respecto a la extracción;
   - datos requeridos vacíos, IDs duplicados o relaciones ambiguas.
5. Una ficha nueva se incorpora a la copia técnica, pero aparece en el directorio operativo solo cuando cumple los criterios de estatus y recibos; no crea una cuenta ni otorga acceso automáticamente.
6. Una ausencia de una única extracción no basta para borrar una ficha o revocar acceso. La política de ausencias debe incluir tolerancia/revisión para distinguir una baja real de un fallo de extracción.
7. Los cambios laborales que puedan afectar el acceso se registran en Autogest y se presentan a RR. HH. para revisión. La sincronización no aplica la decisión de acceso.
8. Ante una diferencia de identificación se conserva el último vínculo y se genera una incidencia revisable. Los documentos cuya titularidad no pueda comprobarse se retienen.
9. El resumen de ejecución informa cantidades de altas, cambios, movimientos para revisión, errores y registros retenidos; nunca debe ocultar fallos como una sincronización exitosa.
10. La importación de recibos conserva estado fuente, totales, detalle y cantidad esperada de conceptos.
11. Un recibo solo es visible al trabajador si:
    - SIGA lo marca con estado autorizado definido por RR. HH.;
    - está completo;
    - la ficha titular coincide inequívocamente;
    - los totales pasan las reglas de conciliación acordadas.
12. Los recibos no autorizados, incompletos, con diferencia de totales o con titularidad ambigua quedan retenidos y trazables; no se eliminan.

### 5.4 Consulta de recibos del trabajador

1. La consulta deriva la ficha exclusivamente del usuario autenticado y su vínculo vigente.
2. El backend aplica titularidad en listado, filtros, detalle y cualquier descarga futura.
3. Alterar el ID/URL no revela recibos de otras personas.
4. El período se muestra con mes y año en español, preservando valor fuente y ejercicio para filtrar.
5. Los filtros mínimos son ejercicio y mes/período legible.
6. El detalle muestra conceptos, totales, neto, fecha de pago si está disponible y puesto/unidad cuando exista una descripción confiable.
7. Un dato faltante se presenta como no disponible; no se sustituye con una interpretación inventada.

### 5.5 Consulta de recibos por RR. HH.

1. Un permiso específico habilita búsqueda de recibos de cualquier ficha.
2. RR. HH. puede buscar empleado, seleccionar ficha y navegar los recibos visibles conforme al estado de publicación.
3. El flujo debe mostrar claramente la identidad del titular para evitar consultas o acciones sobre la ficha equivocada.
4. Las consultas deben registrar usuario operador, empleado consultado, momento y contexto mínimo requerido por auditoría.
5. La consulta transversal no permite modificar recibos ni cambiar datos de SIGA.
6. `super-admin` recibe el permiso transversal. Los demás administradores técnicos lo requieren expresamente.

### 5.6 Constancia de trabajo

1. La constancia se genera para la ficha vinculada de la persona autenticada con acceso habilitado y permiso de emisión propia, o por un operador con permiso de emisión transversal. En ambos casos se aplican los requisitos laborales del documento.
2. El texto debe utilizar tratamiento gramatical basado en el sexo disponible y validado por RR. HH.:
   - masculino: «el ciudadano»;
   - femenino: «la ciudadana»;
   - dato desconocido/no binario/no disponible: redacción neutral («la persona»), sin inferirlo por el nombre.
3. Debe incluir datos fuente vigentes disponibles: nombre, documento de identidad, fecha de ingreso, unidad y cargo/descripción de puesto.
4. Debe identificar el tipo de relación laboral —por ejemplo, fijo, contratado, pensionado o jubilado— según un mapeo oficial de estados/categorías confirmado por RR. HH.
5. No debe mostrar sueldo, cargo, fecha o tipo laboral si el dato no está presente o no tiene semántica confirmada. El documento debe indicar el dato como no disponible o excluirlo según la plantilla aprobada.
6. El firmante se resuelve desde SIGA/estructura orgánica: unidad competente, cargo directivo y persona titular vigente en la fecha de emisión. Si no puede resolverse inequívocamente, no se emite como documento final; se informa la causa o se deriva a RR. HH.
7. Cada emisión guarda una instantánea de los datos utilizados, fecha/hora, emisor, identificador único y versión de plantilla.
8. El documento debe incorporar un QR o código de verificación que apunte al verificador del portal.
9. El QR no debe contener datos personales en claro. Debe identificar una emisión mediante token no predecible y permitir verificar integridad, autenticidad y estado del documento.
10. El verificador informa si el documento es válido, revocado o inexistente y muestra solo la información mínima aprobada por privacidad.
11. La vista imprimible respeta el membrete institucional y formato de página acordado. La primera versión puede usar impresión del navegador/guardar como PDF si satisface los requisitos de formato.
12. Si la constancia todavía no tiene reconocimiento legal o firma institucional aprobada, debe estar marcada «DEMO»/«SIN VALIDEZ OFICIAL» y no presentarse como constancia oficial.
13. La vigencia de seis meses observada en el ejemplo se considera pendiente de confirmación institucional, no regla asumida.
14. En la demo se registra una emisión con instantánea y hash SHA-256, y el QR abre un verificador público. Este comprueba que la instantánea coincide con el hash registrado; no constituye firma digital ni acredita por sí sola validez oficial.
15. El nombre del firmante solo se presenta como persona titular si una ficha SIGA permite resolver de forma única el puesto/unidad de Dirección de Talento Humano. Si no hay coincidencia inequívoca, la plantilla identifica la Dirección como firmante institucional y señala que el nombre no pudo resolverse en SIGA.

### 5.7 Verificación de recibos

1. La consulta imprimible de un recibo registra una emisión vinculada al recibo y a una instantánea de los campos y conceptos mostrados.
2. El QR usa una referencia opaca y lleva a un verificador público que compara la instantánea con el hash almacenado.
3. El verificador muestra titular, período, nómina y totales/conceptos necesarios para que la persona compare el documento, sujeto a la aprobación de privacidad institucional.
4. La demo informa explícitamente que la verificación de integridad no sustituye firma electrónica institucional ni convierte la copia en documento oficial.

### 5.8 Comprobante anual AR-C

1. El AR-C se importa exclusivamente desde `public.autogest_arc_anual`; el desglose mensual se importa desde `public.autogest_arc_mensual`. No usar `public.arc`.
2. Autogest conserva una copia propia anual por trabajador/ejercicio y sus filas mensuales asociadas, incluyendo todos los campos fuente y `data_status`, para consulta aun cuando SIGA no esté disponible.
3. La plantilla imprimible sigue el ejemplo institucional: beneficiario, identificación/RIF si están disponibles, período, agente de retención, detalle mensual de remuneración/ISLR y totales anuales.
4. Se debe mantener visible `data_status`. Mientras indique `CALCULADO_DESDE_NOMINA_VALIDAR`, el documento debe marcarse como demo/experimental y no presentarse como AR-C oficial.
5. La clasificación de conceptos —especialmente pensiones y jubilaciones— requiere aprobación de Nómina/Impuestos antes de atribuir validez fiscal.
6. Cada vista/impresión crea una emisión con instantánea y hash; su QR conduce al verificador público de integridad utilizado por los demás documentos.

## 6. Requerimientos no funcionales y seguridad

1. Denegación por defecto y autorización server-side para cada acción.
2. Separación de permisos: administrar usuarios, gestionar vínculos, consultar recibos propios, consultar recibos globales de RR. HH., ejecutar sincronización y emitir/verificar constancias.
3. Los datos de recibos y documentos son información personal sensible: minimizar exposición en logs, URLs, QR, errores y métricas.
4. Registrar operaciones relevantes sin guardar contraseñas, secretos de conexión ni contenidos financieros innecesarios en logs.
5. El importador SIGA es de solo lectura y usa credenciales dedicadas; no usa `postgres` en producción.
6. La sincronización debe tener timeout, límites por lotes, transacción local y recuperación ante fallos sin dejar snapshots parciales visibles.
7. La interfaz y documentos deben ser utilizables en desktop y móvil; impresión debe priorizar hoja tamaño carta y conservar el membrete.
8. Los datos históricos no se borran automáticamente por cambios de estado ni por una ausencia temporal de SIGA.
9. Las reglas de verificación de QR deben resistir enumeración, alteración de parámetros y falsificación de documentos.
10. Deben existir retención y acceso administrativo acordes a políticas institucionales por definir.

## 7. Criterios de aceptación

### 7.1 Directorio/vínculos

- Una ficha nueva de SIGA aparece en el directorio sin crear usuario automáticamente.
- Una ficha activa sin recibos en la ventana vigente queda fuera del directorio operativo y aparece en el resumen de excepciones, sin borrar su ficha ni revocar su cuenta automáticamente.
- Una ficha con recibos históricos, pero sin recibos en la ventana vigente, no aparece como trabajador operativo actual; su historial se conserva y no se etiqueta como egresada sin confirmación de SIGA/RR. HH.
- El operador puede vincular una cuenta existente a una ficha inequívoca.
- Una ficha o cuenta ya vinculada no puede asociarse a otra sin flujo autorizado y auditado.
- Los datos laborales importados no se pueden editar desde el CRUD generado.
- Las coincidencias ambiguas se muestran para revisión y nunca se resuelven por nombre únicamente.

### 7.2 Sincronización

- Dos ejecuciones con la misma extracción producen el mismo padrón, recibos y vínculos.
- Una baja/cambio de estado confirmado genera un movimiento para revisión sin cambiar el acceso. La decisión manual conserva la cuenta y el historial.
- Una extracción incompleta, caída de conexión o discrepancia no publica un snapshot parcial ni se reporta como éxito.
- Los recibos sin titularidad inequívoca o con diferencias quedan retenidos con motivo identificable.
- El resumen de sincronización presenta cantidades y fallos verificables.

### 7.3 Recibos

- Un trabajador solo ve recibos de su ficha en listado y detalle, incluso manipulando rutas o filtros.
- RR. HH. con permiso global puede buscar y consultar fichas distintas, y la consulta queda auditada.
- Un usuario sin permiso global no puede consultar recibos de terceros aunque tenga permisos administrativos distintos.
- Los períodos se presentan como mes/año en español y filtran resultados correctamente.
- Recibos no autorizados, incompletos o retenidos no se muestran como publicados.

### 7.4 Constancias

- Los datos personales y laborales corresponden a la ficha autenticada o seleccionada por RR. HH.
- Tratamiento y tipo laboral siguen reglas aprobadas; si faltan datos, no se inventan.
- El firmante corresponde al titular vigente de la estructura aplicable en la fecha de emisión.
- Cada emisión tiene identificador verificable y snapshot inmutable de los datos usados.
- Alterar el contenido de una copia no permite que el verificador la valide como auténtica.
- Un QR válido no expone información personal innecesaria.
- Cuando la emisión no tenga validez oficial aprobada, la marca de demo es visible tanto en pantalla como en impresión.

### 7.5 Calidad

- Pruebas cubren permisos, ownership, revocación, idempotencia, extracción fallida, reconciliación, auditoría y QR.
- ESLint, TypeScript, Pint, pruebas Pest y build frontend pasan en CI.
- La demo usa datos locales aprobados y no comparte credenciales/datos reales fuera de los entornos autorizados.

## 8. Dependencias y decisiones pendientes

El PRD no debe considerarse listo para implementación final hasta cerrar o registrar como bloqueo estos puntos:

1. **Diccionario oficial de estatus SIGA:** descripción y semántica de cada código, incluyendo `AC`, `CT`, `EG`, jubilado/pensionado y estados de licencia/suspensión.
2. **Regla de acceso por tipo laboral:** qué categorías mantienen acceso de autogestión y cuáles solo pueden ser atendidas por RR. HH.
3. **Baja y ausencia:** qué evidencia debe revisar RR. HH., quién puede aplicar la decisión de acceso y cómo escalar ausencias repetidas. La sincronización nunca revoca acceso por sí sola.
4. **Fuente del firmante:** vista o relación oficial de estructura orgánica, unidad, cargo y persona vigente; la vista actual de empleados no contiene esa identidad.
5. **Datos gramaticales:** disponibilidad, calidad y uso permitido del dato de sexo; política para casos sin valor.
6. **Cargo legible:** fuente oficial que convierta códigos de puesto en descripción vigente.
7. **Integridad de recibos:** tolerancias de conciliación, reglas de redondeo y qué campos determinan que el detalle esté completo.
8. **Constancia oficial:** texto aprobado por RR. HH./asesoría jurídica, autoridad firmante, vigencia, firma requerida y posibilidad de revocación.
9. **Verificador QR:** datos que se muestran públicamente, autenticación si aplica, retención y revocación de una emisión.
10. **Operación de sincronización:** manual en primera entrega o programada desde el MVP; operador responsable, frecuencia, alertas y reintentos.
11. **Permiso de RR. HH.:** grupos/roles concretos que pueden consultar globalmente y política de auditoría/retención.
12. **Alcance de egresados:** confirmar si RR. HH. puede emitir constancias históricas a egresados sin acceso activo.

## 9. Riesgos y mitigaciones

| Riesgo | Impacto | Mitigación |
|---|---|---|
| Interpretar incorrectamente códigos SIGA | Acceso indebido o revocación errónea | Diccionario aprobado por RR. HH.; estados desconocidos quedan en revisión |
| Asociar cuenta y ficha por nombre | Exposición de datos de terceros | Identificador inequívoco, confirmación y restricciones de unicidad |
| Pérdida o inconsistencia temporal de SIGA | Bajas falsas o snapshot incompleto | Extracción consistente, no borrar por ausencia única y conservar último snapshot válido |
| RR. HH. consulta recibos sin trazabilidad | Riesgo de privacidad y auditoría | Permiso específico y registro de consultas |
| Cargo/firmante desactualizado | Constancia incorrecta | Resolver contra fuente oficial vigente y bloquear emisión ambigua |
| QR solo visual o predecible | Falsificación/filtración | Token opaco, emisión registrada, integridad criptográfica y verificador |
| Tratar una demo como documento oficial | Riesgo institucional/legal | Marca de demo hasta aprobación formal de contenido y firma |
| Scaffold genera mutaciones de fuente | Alteración local de datos oficiales | Modo read-only para atributos fuente; acciones locales explícitas y auditadas |

## 10. Secuencia propuesta de entrega

La implementación puede dividirse para reducir riesgo:

1. **Fundación de datos y permisos:** contrato SIGA, directorio de solo lectura, sincronización idempotente, clasificación de registros y auditoría.
2. **Identidad y ciclo laboral:** interfaz de vínculos, autorización por estado aprobado y pruebas contra acceso cruzado.
3. **Recibos trabajador/RR. HH.:** listado, filtros por mes/año, detalle propio y consulta global auditada.
4. **Constancias:** fuente de firmante, texto legal aprobado, snapshot de emisión, QR/verificador e impresión.
5. **Operación:** decisión de frecuencia, monitoreo, alertas, reintentos y credencial dedicada de SIGA para el entorno objetivo.

No se recomienda iniciar la etapa 4 con datos de firmante o estados laborales inferidos. Los puntos pendientes de §8 deben resolverse antes de habilitar emisión oficial.
