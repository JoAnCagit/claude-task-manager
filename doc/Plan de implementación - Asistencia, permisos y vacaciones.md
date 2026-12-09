# Plan de implementación: asistencia, permisos y vacaciones

*Base: el checklist de la reunión, revisado contra el código el 7 de diciembre de 2026. Este plan cubre solo lo que falta o está hecho en parte.*

## Supuestos

- **No hay forma de importar los datos de CIRA**, así que no se migran. La información inicial (servidores, contratos, saldos de vacaciones y plan de vacaciones) sale de los Excel que entregue Talento Humano y se carga con las plantillas de la carga masiva.
- Las tareas que dependen de un Excel o de un formato del cliente **no se empiezan hasta tenerlo**: las columnas y el diseño salen del documento real.
- Meta: entregar a fines de enero para que Talento Humano use el sistema desde el primer mes.

## Capacidad y alcance

Lo pendiente suma unos **60 días de desarrollo** (estimación gruesa, con pruebas y manuales). Entre el 8 de diciembre y el 29 de enero hay unos 36 días hábiles. Con una sola persona no cabe todo, por eso el plan separa:

- **Imprescindible para enero:** unos 32 días más 4 de pruebas y capacitación. Ocupa todo el tiempo disponible, sin margen.
- **Después de la entrega:** el resto.

Las tareas imprescindibles se dividen en tres bloques según lo que necesitan para empezar:

| Bloque | Qué necesita | Días |
| --- | --- | --- |
| A. Se empiezan ya | Nada del cliente | 18,5 |
| B. Esperan una decisión | Respuesta del cliente en reunión | 4 |
| C. Esperan un documento | Excel o formato del cliente | 9,5 |

Si una tarea del bloque A se atrasa o un documento llega tarde, estas son las primeras que pasan a después de la entrega, porque hoy tienen alternativa: A8 (calendario; existe la lista por equipo), A11 (feriado no planificado; se puede recalcular a mano) y C5 (PDF del reporte; existe el Excel).

## Criterios comunes para cerrar cada tarea

- Manual del módulo actualizado (`backend/resources/manuales/<modulo>/`) y archivos nuevos agregados a su `mapa.json`.
- Pruebas automáticas con `DatabaseTransactions`, sin borrar datos.
- Permisos `can*` y alcance por equipo según la guía de Resources de Filament.
- Mensajes de error claros y textos sin mayúsculas sostenidas.
- Validado en el servidor de pruebas con datos reales.

---

## Lo que depende del cliente

### Documentos

La fecha límite es la última que permite terminar la tarea antes de fines de enero. Si llega antes, la tarea se adelanta y se cambia por una del bloque A.

| Documento | Tarea | Fecha límite | Si no llega a tiempo |
| --- | --- | --- | --- |
| «Distributivo» en Excel (nombres, cédula, remuneración), con fecha de ingreso y de nacimiento | C1 | 8 de enero | No hay servidores cargados: no se puede arrancar |
| Saldos de vacaciones por servidor | C1 | 8 de enero | Los saldos se cargan a mano o se arranca sin saldos |
| Plan de vacaciones 2027 en Excel | C2 | 8 de enero | Talento Humano registra el plan en pantalla, servidor por servidor |
| Lista de licencias y permisos con su normativa | C3 | 8 de enero | Se arranca con el catálogo LOSEP actual |
| Formato de asignación de jornadas (horarios rotativos) | C4 | 8 de enero | Se usa la plantilla actual de planificación de jornadas |
| Formato de acción de personal del Ministerio de Trabajo y texto de cada tipo | C6 | 15 de enero | La acción de personal arranca con el formato actual |
| Formato de liquidación de vacaciones | C7 | 15 de enero | Se arranca con la liquidación anual actual |
| Formatos de reportes (individual y consolidado por jefe) | C5 | 15 de enero | El reporte de asistencia sale solo en Excel |
| Formato de certificados de trabajo | P10 | Después de la entrega | Se mantiene el certificado actual |

### Decisiones

| # | Decisión | Tarea | Se necesita antes de |
| --- | --- | --- | --- |
| D1 | Flujo de aprobación: ¿jefe → Talento Humano, o jefe → director → Talento Humano? ¿Qué tipos escalan a director o máxima autoridad? | B1 | 18 de diciembre |
| D2 | Quién aprueba a directores y jefes; flujo de las oficinas técnicas | B1 | 18 de diciembre |
| D3 | Qué tipos van en cada una de las dos bandejas de Talento Humano | B2 | 18 de diciembre |
| D4 | Puntos de marcación (sedes) con su ubicación | Configuración, no desarrollo | 15 de enero |
| D5 | Qué hacer con quien no planifica vacaciones (¿autoasignar?) | P3 | Después de la entrega |
| D6 | Firma automática de certificados: ¿se guarda la clave del certificado cifrada, o el firmante la escribe cada vez? | P9 | Después de la entrega |
| D7 | WhatsApp o SMS: proveedor y presupuesto | P13 | Después de la entrega |

---

## Bloque A. Se empiezan ya (imprescindible)

### A1. Cerrar el riesgo de la terminal de sede · 1,5 días
- Hoy el enlace de la terminal es público y en sedes presenciales no comprueba la ubicación ni el equipo.
- Registrar cada equipo de la sede: Talento Humano habilita el equipo una vez y este guarda un identificador que se envía en cada marcación. Las marcaciones de un equipo no registrado se rechazan.
- Opción de rangos de IP por sede (red de la oficina) como segunda comprobación. Esto también resuelve el punto de «wifi de la oficina».
- Botón para cambiar el enlace de una sede si se filtra.

### A2. Devolver para corregir y reenviar · 2 días
- Agregar «Devolver» al modal de `GestionarAprobacionAction`, junto a Aprobar y Rechazar, con motivo obligatorio.
- Nuevo estado «Devuelta para corregir» en las ausencias, igual al que ya existe en `EstadoProgramacionVacaciones`.
- `PermisoService::esEditable` permite editar la solicitud devuelta, y al reenviarla el flujo empieza de nuevo.

### A3. Talento Humano edita y comenta antes de aprobar · 2 días
- En el paso de Talento Humano, acción «Corregir» para cambiar el tipo, las fechas y las observaciones. Se vuelve a validar con `PermisoService::preparar` (cruces, límite y saldo).
- Los cambios quedan en la auditoría y se avisa al servidor.
- Comentarios intermedios: historial de observaciones visible en la solicitud, sin necesidad de decidir.

### A4. Avisos por correo y plazo correcto · 1 día
- `AusenciaNotification` envía por campana y correo, como ya lo hace `VacacionesNotification`.
- Activar el correo en la regla «pendiente de revisión» (`NotificacionSeeder`).
- El plazo del recordatorio cuenta desde que la solicitud llegó al aprobador actual, no desde que se creó.

### A5. Revisión de Talento Humano antes de emitir la acción de personal · 2 días
- La acción que sale de un permiso nace «En revisión», no «Aprobada». Talento Humano la revisa, la puede corregir y la confirma.
- Los efectos (marcaciones de vacaciones, comisión) se aplican al confirmar, no al crear. Hay que revisar con cuidado los handlers de `app/Services/AccionesPersonal/Handlers/`.

### A6. Recordatorios de firma · 0,5 días
- Ampliar `AlertasMovimientosService::firmasPendientes` a las acciones confirmadas que aún no tienen todas las firmas.

### A7. Fecha límite de planificación de vacaciones · 1 día
- `PlanVacacionesService::recibePropuestas` debe respetar `fecha_limite_propuestas`.
- Recordatorios a quien no ha planificado, 15, 7 y 1 días antes del cierre.

### A8. Calendario de vacaciones para el jefe · 2 días
- Página con vista mensual de las vacaciones del equipo, con el mismo alcance que `ProgramacionesVacacionesTable`.

### A9. Aviso mensual de quién está de vacaciones · 0,5 días
- Comando programado el día 1 de cada mes en `routes/console.php`: envía a cada jefe la lista de su equipo con vacaciones en el mes.

### A10. Marcar fuera de zona con autorización del jefe · 2,5 días
- El teléfono permite marcar fuera de la zona. La marcación queda como «Fuera de zona, pendiente» (la marca «Fuera de zona» ya existe para la terminal sin conexión).
- El jefe la aprueba o rechaza en `AprobacionMarcaciones`. Si la rechaza, se trata como no marcada.
- Cambios en `frontend/src/pages/marcacion/MarcarPage.vue` y `MarcacionTelefonoService`.

### A11. Feriado no planificado y suspensión de jornada · 2 días
- Nuevo tipo de feriado «no planificado», con opción de media jornada (hora de inicio).
- Al registrarlo, un proceso convierte las faltas ya registradas de ese día y alcance en «Feriado» y recalcula la jornada, sin que cada servidor tenga que justificar.

### A12. Baja de servidores · 1,5 días
- `CesacionFuncionesHandler` desactiva el usuario en la fecha de salida (o la programa, si es futura).
- El jefe inmediato puede gestionar las justificaciones del exservidor durante un plazo configurable después de la salida.

## Bloque B. Esperan una decisión (imprescindible)

### B1. Flujos por tipo y jerarquía · 3 días · D1 y D2
- Permitir flujos por tipo de ausencia, y usar el flujo de la clase de permiso cuando el tipo no tenga uno propio.
- Cambiar `FlujoAprobacionService::depurarAprobadores`: si quien solicita es jefe o director, la aprobación sube a su superior (director de área y luego máxima autoridad) en lugar de saltarse el paso.
- Ajustar el flujo por defecto de `PermisoService::asegurarFlujo` a lo que decida el cliente.
- Si se decide, flujo propio para las oficinas técnicas.

### B2. Dos bandejas de Talento Humano · 1 día · D3
- Pestañas en la aprobación de ausencias: «Acciones y vacaciones» y «Licencias», filtradas por clase o tipo.

## Bloque C. Esperan un documento (imprescindible)

### C1. Carga inicial de servidores y saldos · 1,5 días · Distributivo y saldos
- Adaptar las plantillas existentes (`ImportacionServidores`, `ImportacionContratos`, `ImportacionSaldosVacaciones`) a las columnas de los Excel del cliente, o preparar la conversión de sus archivos a las plantillas.
- Probar la carga en el módulo de migración (probar, aplicar y revertir) antes de aplicarla en producción.

### C2. Importar el plan de vacaciones 2027 · 1,5 días · Excel del plan
- Nuevo `ImportacionProgramacionesVacaciones` que herede de `ImportadorExcel` (`app/Services/Importaciones/`) y se registre en `CatalogoImportaciones`.
- Las columnas salen del Excel del cliente (como mínimo: cédula, fecha de inicio y número de días).
- Crea `ProgramacionVacaciones` en estado aprobado. Valida el saldo con `SaldoVacacionesService`; si no alcanza, informa la fila en lugar de rechazar todo el archivo.
- Requiere que C1 esté cargado (servidores y saldos).

### C3. Revisar el catálogo de permisos y licencias · 0,5 días · Lista con normativa
- Comparar la lista del cliente con el catálogo de tipos de ausencia y ajustar tipos, límites, clase y si generan acción de personal.

### C4. Adaptar la carga de jornadas a su formato · 1 día · Formato de asignación de jornadas
- La planificación de jornadas ya se importa por Excel (`PlanificacionJornadaService::importarExcel`). Ajustarla al formato que usa el cliente, si es distinto.

### C5. Reporte de asistencia en PDF · 1,5 días · Formatos de reportes
- Exportación a PDF, individual y consolidada, en `ReportesAsistencia` (horas, sobretiempos y atrasos), con el diseño de los formatos del cliente.

### C6. Acción de personal en formato del Ministerio de Trabajo · 2 días · Formato y textos
- Rehacer `resources/views/pdf/accion-personal.blade.php` con las secciones oficiales: situación actual y propuesta, responsables, registro y control, y recepción del servidor.
- Texto de explicación por tipo, configurable en el catálogo de tipos.

### C7. Reporte de vacaciones y liquidación · 1,5 días · Formato de liquidación
- Exportar a Excel y PDF el detalle de movimientos de cada servidor.
- Reporte por servidor y período con días autorizados, usados y saldo, según el formato de liquidación del cliente.

---

## Después de la entrega

| # | Tarea | Días | Depende de |
| --- | --- | --- | --- |
| P1 | Roles y orden de firmas en la acción de personal (responsable, revisor, validador, registrador) | 3 | — |
| P2 | Firma electrónica dentro del sistema: primero una prueba técnica con el .p12 del servidor (TCPDF ya está instalado); lo decisivo es que la firma valide en FirmaEC. Si no valida, se mantiene firmar fuera y subir el PDF | 1 + 3 | — |
| P3 | Autoasignación de fechas a quien no planificó | 2,5 | D5 |
| P4 | Aviso a quien tiene días que van a caducar, a un número de días antes del corte | 1 | — |
| P5 | Talento Humano cambia las fechas de una solicitud en trámite y el servidor acepta con firma electrónica | 2 | P2 |
| P6 | Comisiones con lugares libres (puntos en el mapa con radio) en el acceso temporal | 2,5 | — |
| P7 | Importar por Excel el catálogo de horarios y la asignación a grupos | 2 | Formato de jornadas |
| P8 | Nombres de las cuatro marcaciones (entrada, salida almuerzo, regreso almuerzo, salida) | 0,5 | — |
| P9 | Certificados con firma electrónica | 1 | P2 y D6 |
| P10 | Solicitud de certificado por ticket, con carga del PDF firmado a mano | 2 | Formato de certificados |
| P11 | Alertas por días seguidos sin marcas y plazo para justificar que el sistema haga cumplir | 2 | — |
| P12 | Resumen de la evidencia con IA para el jefe (propuesta) | 1 | — |
| P13 | Canal de WhatsApp o SMS con escalamiento a los 10 días | Por estimar | D7 |
| P14 | Aviso general de cumpleaños diario (hoy es mensual) | 0,5 | Confirmar con el cliente |

---

## Calendario propuesto (una persona)

| Semana | Tareas | Días |
| --- | --- | --- |
| 8 al 11 de diciembre | A1, A2, A9 | 4 |
| 14 al 18 de diciembre | A3, A4, A11 | 5 |
| 21 al 31 de diciembre | B1, B2, A5, A7 | 7 |
| 4 al 8 de enero | A8, A10, A6 | 5 |
| 11 al 15 de enero | C1, C2, C3, C4 | 4,5 |
| 18 al 22 de enero | C5, C6, C7 | 5 |
| 25 al 29 de enero | A12, pruebas en el servidor de pruebas, ajustes y capacitación | 5 |

Riesgos del calendario:
- **Sin margen:** el calendario ocupa todos los días disponibles. Ante cualquier retraso se aplica el orden de la sección «Capacidad y alcance».
- **Documentos tarde:** el bloque C está al final porque depende del cliente. Si los Excel de servidores, saldos y plan de vacaciones no llegan antes del 8 de enero, la carga inicial se hace la última semana, junto con las pruebas, o después de la entrega.
- **Decisiones tarde:** si D1 a D3 no llegan antes del 18 de diciembre, se arranca con el flujo actual (jefe → director → Talento Humano) y una sola bandeja, y B1 y B2 pasan a enero en lugar de A8.
- **Excel distintos de las plantillas:** si los archivos del cliente vienen muy desordenados, C1 y C2 pueden crecer.
