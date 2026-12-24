# Matriz de trazabilidad de requisitos

Estados: ✅ hecho · 🟡 parcial · ❌ pendiente · TODO-NORMATIVA (dato oficial no confirmado en `docs/normativa/`).
Referencias: OTMS = Orden TMS/369/2019; MD = Modelo de datos SEPE (nov. 2019); WSDL = ProveedorCentroTFWS.

| ID | Requisito | Referencia | Implementación | Prueba | Estado |
|----|-----------|------------|----------------|--------|--------|
| R-2.1.1 | Informes generados automáticamente | OTMS Anexo V.B | Datos precalculados por tareas programadas; `report.php` los presenta sin intervención manual | `report_test` | ✅ |
| R-2.1.2 | Filtros por alumno, grupo, módulo, UF e intervalo de fechas | OTMS Anexo V.B | `report.php` (módulo/UF, rango de fechas, grupo/acción), `student.php` (alumno) | `report_test::test_filters` | ✅ |
| R-2.1.3 | Cobertura de todas las áreas (recursos, foros, chat, mensajería, evaluaciones) | OTMS Anexo V.B | `usage_aggregator` (todas las áreas por componente) + `followup::build` (áreas, participación) | `report_test`, `usage_aggregator_test` | 🟡 |
| R-2.1.4 | Totales, medias y porcentajes | OTMS Anexo V.B | `followup::summary`, `presenter` (totales, medias, porcentajes) | `report_test::test_build` | ✅ |
| R-2.1.5 | Impresión, CSV y XML (`docs/xml-schema.md`) | OTMS Anexo V.B | Vista de impresión `report.php?format=print`; `export\csv`, `export\xml` (`docs/xml-schema.md`, `docs/followup.xsd`) | `report_test::test_exports` | ✅ |
| R-2.1.6 | Acceso por perfil: alumno / tutor / administración | OTMS Anexo V.B | `local\access` + capacidades; alumno ve lo suyo, tutor sus grupos, administración todo (solo lectura) | `report_test::test_access` | ✅ |
| R-2.1.7 | Estadística y gráficos (Chart API): accesos, participación, tiempos, actividades, resultados | OTMS Anexo V.B | `presenter::charts` (core Chart API: barras de tiempo y aprobados por módulo/UF, sectores de accesos por área) | `report_test::test_templates_render` | ✅ |
| R-2.1.8 | Puntuación final 0,30·proceso + 0,70·prueba final (≥ 5), convocatoria 1.ª/2.ª, configurable | OTMS Anexo V.B | `local\score_calculator` (pesos, nota mínima y convocatorias del perfil normativo) | `score_calculator_test` | ✅ |
| R-2.1.9 | % que superan cada módulo, todos y FCT | OTMS Anexo V.B | `followup::node_summary/summary` (superan cada módulo, todos y FCT) | `report_test::test_build` | ✅ |
| R-2.1.10 | Perfil del alumnado y de tutores (campos de perfil + asistente + encuesta mod_feedback) | OTMS Anexo V.B / MD | `classes/local/profile_field_wizard.php`, `profilefields.php`; origen desde mod_feedback pendiente (hito 4) | `cmrole_and_wizard_test` | 🟡 |
| R-2.1.11 | Altas, modificaciones, bajas con causas (catálogo configurable) | OTMS Anexo V.B | `usage_aggregator` (eventos de matrícula), `cause_manager` (catálogo configurable de causas); UI de asignación de causa en hito 4 | `usage_aggregator_test` | 🟡 |
| R-2.1.12 | Identificación de acciones (familia, nivel, CCAA, fechas, módulos y UF) | OTMS Anexo V.B | `classes/local/action_manager.php`, `manage.php` (datos de acción); informes en hito 4 | `action_manager_test` | 🟡 |
| R-2.2.1 | Monitorización de entrada, duración y frecuencia | OTMS Anexo IV | `usage_aggregator` + tabla `local_customreport_usage` (primer/último acceso, accesos y tiempo por día); vista del tutor en hito 4 | `usage_aggregator_test` | 🟡 |
| R-2.2.2 | Registro continuo del progreso | OTMS Anexo IV | `progress_calculator` + `local_customreport_progress` (completadas, media de proceso, pruebas finales 1.ª/2.ª) | `progress_test` | ✅ |
| R-2.2.3 | Traza de participación en foros/debates/chats | OTMS Anexo IV | Participaciones (foros, chat, mensajes) en `local_customreport_usage.participations` | `usage_aggregator_test` | 🟡 |
| R-2.2.4 | Informe del alumno por módulo/UF con descarga e impresión | OTMS Anexo IV | `student.php` (informe del alumno por módulo/UF, impresión y CSV) | `report_test::test_templates_render` | ✅ |
| R-2.2.5 | API pública `\local_customreport\api\progress` | Diseño | `classes/api/progress.php` (`get_user_progress`, con comprobación de capacidades) | `progress_test` | ✅ |
| R-2.2.6 | Indicadores y avisos al tutor | OTMS Anexo IV | `local\indicators`, `tutor.php`; aviso automático (Message API) no implementado (opcional) | `report_test::test_indicators` | 🟡 |
| R-2.3.1 | Rol «Seguimiento Administración competente» solo lectura | OTMS Anexo V.B | `local\inspector_role` (rol `customreportinspector`, solo capacidades de lectura) | `report_test::test_inspector_role` | ✅ |
| R-2.3.2 | Comprobación de que el rol no tiene capacidades de escritura | OTMS Anexo V.B | `check\inspector_readonly` (status check) + `inspector_role::find_violations` | `report_test::test_inspector_role` | ✅ |
| R-2.3.3 | Página de inicio del inspector | OTMS Anexo V.B | `inspector.php` | smoke test manual (STATUS.md) | ✅ |
| R-2.4.1 | SOAP 1.1 document/literal conforme al WSDL | OTMS Anexo V.A / WSDL | `ws/seguimiento.php`, `classes/sepe/service.php` (DOMDocument, sin ext-soap), `ws/ProveedorCentroTFWS.wsdl`, `ws/schema/*.xsd`; HTTPS obligatorio | `sepe_service_test` | ✅ |
| R-2.4.2 | WS-Security UsernameToken PasswordText | OTMS Anexo V.A | `classes/sepe/security.php` (UsernameToken, solo PasswordText; hash con password_hash); credenciales en `wsadmin.php` | `sepe_service_test::test_authentication` | ✅ |
| R-2.4.3 | Operaciones crearCentro…eliminarAccion y códigos de retorno -2…2 | OTMS Anexo V.A / WSDL | `service` (6 operaciones; respuestas validadas contra salida.xsd); fixtures en `tests/fixtures/ws/` | `sepe_service_test` | ✅ |
| R-2.4.4 | Reglas de ciclo de vida (30 días disponibilidad, 90 días seguimiento) | OTMS Anexo V.A | `classes/sepe/lifecycle.php`, `builder.php` (datos por fase), `store.php` (fechas) | `sepe_service_test::test_lifecycle`, `test_linked_action_tracking_data` | 🟡 |
| R-2.4.5 | Registro de peticiones/respuestas con retención | OTMS Anexo V.A | `store::log` (sin contraseña), `store::purge_log` y tarea `purge_deferred`; ajuste `logretentiondays` | `sepe_service_test::test_log_and_retention` | ✅ |
| R-2.4.6 | Límite de autenticaciones fallidas con bloqueo temporal | Diseño (seguridad; no lo exige el Anexo V.A) | `classes/sepe/throttle.php`; ajustes `ws_lockout*` y `ws_trustedips`; bloqueos activos en `wsadmin.php`; decisión en `docs/ws.md` | `throttle_test` | ✅ |
| R-2.5.1 | Metadatos de acción formativa | MD | `db/install.xml` (local_customreport_action), `classes/form/action_form.php`, `manage.php`; tablas propias (decisión en STATUS) | `action_manager_test` | ✅ |
| R-2.5.2 | Módulos formativos y UF con horas | MD | `classes/local/structure_manager.php`, `structure.php` | `structure_manager_test` | ✅ |
| R-2.5.3 | Rol evaluativo de actividades | OTMS Anexo V.B | `classes/local/cmrole_manager.php`, `roles.php`; sugerencia desde format_customtiles solo como aviso/mapeo | `cmrole_and_wizard_test` | 🟡 |
| R-2.5.4 | Perfiles normativos JSON (`presets/`) con importación/exportación | Diseño | `classes/local/profile_manager.php`, `presets/`, `presets.php` (importar/exportar con validación) | `profile_manager_test` | ✅ |
| R-2.5.5 | Imagen institucional configurable | Diseño | Ajustes de 4 logotipos (`branding`), mostrados en informes e impresiones; el plugin no incluye logotipos oficiales | smoke test manual | 🟡 |
| R-2.6.1 | Sesiones y tiempos desde logstore (umbral y cola configurables) | OTMS Anexo V.B | `session_calculator`, `usage_aggregator`; ajustes `sessiongap`, `sessiontail` | `session_calculator_test`, `usage_aggregator_test` | ✅ |
| R-2.6.2 | Agregación incremental por tarea programada | Diseño | Tareas `aggregate_usage` (cada 15 min), `update_progress` (horaria); marca de agua + cursor por usuario | `usage_aggregator_test` | ✅ |
| R-2.6.3 | Documentación del método de estimación | Diseño | README.md | — | ✅ |
| R-2.6.4 | Comprobación de `sessiontimeout` | OTMS Anexo II | `local\compliance::sessiontimeout`, `check\session_timeout`, `compliance.php` | `compliance_test::test_sessiontimeout` | ✅ |
| R-2.7.1 | Privacy API completa (export/borrado aplazado) | RGPD / LOPDGDD | `classes/privacy/provider.php`: metadatos, export y borrado con aplazamiento (`retention`, `purge_deferred`) | `privacy_provider_test` | ✅ |
| R-2.7.2 | Consentimiento informado integrable con tool_policy | RGPD | Textos de consentimiento (es/en) en `legaltexts` de los perfiles; `compliance::consent` comprueba que hay una política vigente en tool_policy. La política se crea a mano en tool_policy (no se automatiza) | `compliance_test` | 🟡 |
| R-2.7.3 | Documentos de identidad en tablas propias, solo vista inspector | RGPD | Tabla `local_customreport_idoc`; solo la usan el servicio web y `wsadmin.php`; en metadatos del provider de privacidad; capacidad `viewidentitydocuments` | `privacy_provider_test`, `sepe_service_test::test_identity` | ✅ |
| R-4.1 | Cumple phpcs, Mustache lint, GPL en cabeceras, lang en/es | Reglas de código | CI `.github/workflows/ci.yml` | CI | 🟡 |
| R-TN-1 | Catálogos oficiales de opciones (nivel formativo, situación laboral, tamaño de empresa, valoración) | MD (no hay catálogo cerrado en `docs/normativa/`) | opciones configurables en el asistente de campos de perfil | — | TODO-NORMATIVA |
| R-TN-2 | Pesos del perfil «Empresa» (0,50/0,50 provisional) | Sin norma: criterio propio | `presets/empresa.json` | `profile_manager_test` | TODO-NORMATIVA |
| R-TN-3 | Texto exacto de consentimiento y destinatario por administración | RGPD / MD punto 4 | `legaltexts` en presets | `profile_manager_test` | TODO-NORMATIVA |
| R-TN-4 | Atribución del tiempo y de la semántica de «acceso» (vista = acceso) y conjunto de eventos de participación | Método propio, explicado en README | `usage_aggregator` | `usage_aggregator_test` | TODO-NORMATIVA |
| R-TN-5 | Informes de Report builder (datasources `progress` y `usage`) | Anexo V.B | `classes/reportbuilder/` | `reportbuilder_test` | ✅ |
| R-TN-6 | `NUM_DOCUMENTO` de 10 caracteres: se rellena con dos espacios a la izquierda («bb» del modelo de datos) | MD B12.1.1.2 | `sepe\identity` | `test_identity` | TODO-NORMATIVA |
| R-TN-7 | `FORMACION_MODALIDAD_TELEFORMACION` del tutor e `INDICADOR_COMPETENCIAS_CLAVE`. Los dos catálogos **sí están** en el modelo de datos (01–04 y 01–03). El primero se envía vacío y el segundo con un valor único para todo el alumnado: es un pendiente de desarrollo, no una duda normativa | MD B11.1.8.1.6 / B12.1.2 | `sepe\builder`, ajuste `ws_keycompetence` | `test_linked_action_tracking_data` | 🟡 |
| R-TN-8 | Tutorías presenciales y evaluación final presencial no se registran en Moodle: se envían vacías | MD B12.1.4.4/5 | `sepe\builder` | — | TODO-NORMATIVA |
| R-TN-9 | `NUMERO_INTENTOS`: el modelo de datos lo define como el total de veces que los participantes han realizado las actividades de aprendizaje. El plugin solo cuenta actividades completadas, sin repeticiones. `NUMERO_ACTIVIDADES_EVALUACION` incluye las pruebas finales y el modelo solo cuenta la evaluación continua. `ETIQUETA_ERROR` se rellena a 250 caracteres (facet del WSDL) | MD B11.1.9.4 / WSDL | `sepe\builder`, `sepe\service` | `sepe_service_test` | 🟡 |
| R-6.1 | Panel de cumplimiento con comprobaciones automáticas enlazadas a esta matriz (`compliance.php`: sessiontimeout, rol inspector, endpoint SOAP, campos de perfil, consentimiento, logotipos, acciones, tarea de agregación) | Plan de hitos | `local\compliance`, `compliance.php` | `compliance_test` | ✅ |

## Requisitos 🟡 pendientes y justificación
- R-2.1.3 / R-2.1.7 / R-2.2.1 / R-2.2.3: se cubren las áreas por componente; no hay desglose de «mensajería» interna más allá de `core\event\message_sent`.
- R-2.1.10 / R-2.1.11 / R-2.1.12: perfiles y causas existen; falta importar respuestas de `mod_feedback` y una interfaz para asignar la causa de baja.
- R-2.2.6: el aviso automático al tutor (Message API) es opcional y no está implementado.
- R-2.4.4: la fase «avance» se completa con lo que Moodle conoce; tutorías presenciales y evaluación final presencial se envían vacías (R-TN-8).
- R-2.5.3: la importación de categorías de format_customtiles se limita a un aviso y un mapeo de sugerencia.
- R-2.5.5: logotipos subidos por el administrador y mostrados en informes; no se incluyen en la exportación XML.
- R-2.7.1: la política de privacidad aplaza el borrado durante el periodo de control; no se anonimiza. El plazo aplicado (90 días) es insuficiente: ver R-8.1.
- R-2.1.6 / R-4.1: accesibilidad WCAG 2.1 AA revisada solo a nivel de marcado (etiquetas, captions, th scope); sin auditoría automática.

## Requisitos detectados en la revisión normativa (diciembre 2026)
Fuentes, vigencia y detalle por modalidad en [`NORMATIVA.md`](NORMATIVA.md). SCE = Manual de gestión del SCE (Resolución 1260/2026). Nada de esta tabla está desarrollado todavía; la justificación de cada ❌ es que la fuente no estaba en el repositorio cuando se planificó el plugin.

| ID | Requisito | Modalidad | Referencia | Situación actual | Estado |
|----|-----------|-----------|------------|------------------|--------|
| R-8.1 | Conservar los datos de seguimiento 4 años desde la justificación | Ambas | SCE 3.2; Instrucciones SEPE 2024, undécima | `local\retention` aplica 90 días fijos | ❌ |
| R-8.2 | Controles periódicos realizados y superados (número y %) y regla del 75 % / 70 % para la prueba final | Teleformación | TMS/368; RD 659/2023 art. 78.3; SCE 2.9.3 | Solo actividades completadas y media de proceso | ❌ |
| R-8.3 | Informe del SCE al 25 % de los controles y al final, con su contenido mínimo | Teleformación | SCE 2.9.3 | Faltan DNI, correo, días de conexión, controles e IP | ❌ |
| R-8.4 | Asistencia por jornada, faltas justificadas o no, y 75 % de horas por curso o módulo | Presencial | TMS/368; RD 659/2023 art. 78.3; SCE 2.8.3 | No se registra asistencia. En el SCE el registro oficial es ATTENDO | ❌ |
| R-8.5 | Nota final del módulo sin decimales en certificados; APTO / NO APTO en especialidades | Ambas | RD 659/2023 art. 78.5; SCE 2.10 | Dos decimales y superado / no superado. El servicio web sí lleva decimales (MD B12.1.4.6) | ❌ |
| R-8.6 | Aviso de abandono: 25 % de los controles sin hacer o sin acceso en el primer 25 % del módulo | Teleformación | SCE 2.9.4 | Hay aviso de alumnado sin acceso en N días, no por porcentaje | 🟡 |
| R-8.7 | Aula virtual: registro de conexiones con entrada y salida por sesión | Presencial | SCE 2.8.4; Instrucciones SEPE 2024 | No se importa el registro de la videoconferencia | ❌ |
| R-8.8 | Tutorías y pruebas presenciales: centro, inicio y fin por participante | Teleformación | MD B12.1.4.4/5; SCE 2.9.3 | Se envían vacías (R-TN-8) | ❌ |
