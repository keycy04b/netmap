# Propuesta: auditoría, búsqueda y respaldos de NetMap

**Estado:** propuesta para revisión. No se han realizado cambios en la aplicación.

## Objetivo

Definir los cambios deseados para las auditorías y explorar formas de mantener la información sincronizada y recuperable. La parte de sincronización y respaldos queda como una iniciativa futura; aquí solo se presentan opciones para decidir su alcance.

## Cambios solicitados para auditoría

### Vista de topología

- Quitar la velocidad de la etiqueta o vista que aparece encima de los enlaces.
- Mantener la velocidad visible en las tarjetas, donde ya se muestra.

### Auditoría del superadministrador

Dentro de la página de auditoría, separar la información en pestañas. Una pestaña debe permitir revisar:

- Creaciones y modificaciones de cuentas, equipos, puertos y enlaces.
- Fecha y hora de cada acción, usuario responsable y elemento afectado.
- Inicios y cierres de sesión de todos los usuarios.

La presentación debe facilitar distinguir quién hizo cada cambio y cuándo ocurrió.

### Auditoría personal del usuario

Cada usuario debe poder consultar información de su propia actividad:

- Inicios y cierres de sus sesiones, incluida la última vez que inició sesión, visible al entrar.
- Cambios realizados por el usuario durante sus sesiones.
- Notificaciones relacionadas con la actividad que le corresponde.
- Una sección general sencilla, como un aviso de que hubo cambios en equipos de determinadas sedes y pisos.

El contenido de esa sección general puede definirse con más detalle posteriormente.

### Búsqueda integrada

Agregar un buscador que reúna los parámetros disponibles en los buscadores de los listados y las funciones de filtrado existentes, además de los datos de auditoría. Según la pantalla y los permisos, podría incluir:

- Usuario, acción, tipo de elemento y elemento afectado.
- Sede, piso, equipo, puerto y enlace.
- Intervalo de fechas y horas.
- Tipo de cambio y resultado de la acción.
- Los filtros y criterios que ya existen en los listados correspondientes.

Los resultados deben respetar los permisos: el superadministrador puede consultar el alcance global y cada usuario, únicamente el alcance que le corresponda.

## Opciones para sincronización, historial y recuperación

El objetivo futuro es que la información de usuarios y administradores esté disponible de forma consistente desde distintas computadoras, con copias de seguridad y recuperación de versiones registradas, incluida la versión más reciente. Estas son alternativas; pueden combinarse.

### Opción A: servidor central y respaldos programados

Todas las computadoras trabajan contra una única instalación central. Se realizan respaldos periódicos de la base de datos y de los archivos.

- **Ventajas:** arquitectura simple; evita mantener bases de datos independientes en cada computadora.
- **Desventajas:** por sí sola no conserva una versión antes de cada cambio; restaurar un respaldo puede revertir también cambios posteriores.
- **Adecuada si:** se prioriza una primera etapa económica y sencilla.

### Opción B: servidor central, registro de cambios y respaldos antes de cambios

Además de los respaldos programados, cada operación importante guarda el estado anterior —o una copia recuperable— antes de modificarlo y registra quién hizo el cambio y cuándo. Se puede recuperar un elemento puntual o volver a una versión elegida.

- **Ventajas:** se acerca directamente al requisito de respaldar antes de cada cambio y permite rastrear modificaciones.
- **Desventajas:** requiere definir qué datos se versionan, cuánto tiempo se conservan y cómo se restauran sin afectar información no relacionada; también aumenta el almacenamiento.
- **Adecuada si:** se necesita recuperación por cambio sin reconstruir el sistema entero.

### Opción C: historial de eventos o versiones (event sourcing)

En vez de sobrescribir únicamente el estado actual, se registra cada operación como un evento ordenado. El estado actual se reconstruye a partir de esos eventos; también se puede reconstruir un estado anterior.

- **Ventajas:** historial detallado y recuperación a un punto registrado; facilita investigar cómo se llegó al estado actual.
- **Desventajas:** es una modificación profunda del diseño; exige gestionar eventos, migraciones, reconstrucción y correcciones de datos con mucho cuidado.
- **Adecuada si:** el historial completo y la reconstrucción histórica son requisitos centrales y se acepta una inversión mayor.

### Opción D: copias locales sincronizadas entre computadoras

Cada computadora conserva una copia local y sincroniza los cambios con otras copias.

- **Ventajas:** podría permitir trabajar sin conexión.
- **Desventajas:** hay que resolver conflictos cuando dos personas modifican lo mismo, duplicados, orden de cambios y posibles pérdidas de sincronización. No es recomendable asumir que una copia local es un respaldo seguro.
- **Adecuada si:** trabajar sin conexión es un requisito explícito.

## Decisiones confirmadas para la implementación

**Se aprueba la opción B, ampliada con funcionamiento local sin conexión.** El servidor será la fuente central cuando esté disponible, pero NetMap deberá permitir continuar trabajando localmente bajo una advertencia visible y sincronizar los cambios pendientes cuando regrese la conexión.

### Requisitos confirmados

1. **Trabajo sin conexión:** permitirlo con una advertencia visible. Los cambios locales deben quedar identificados como pendientes, no como confirmados por el servidor. Al recuperar conexión, sincronizarlos y mostrar el resultado.
2. **Recuperación:** respaldar la base de datos y permitir recuperar tanto registros individuales como la base de datos completa. Las imágenes y demás archivos subidos también forman parte del respaldo.
3. **Retención:** conservar versiones y respaldos durante 15 días.
4. **Restauraciones:** no requieren aprobación previa, pero cada restauración debe generar un registro de auditoría con fecha, responsable, alcance y resultado.
5. **Auditoría por roles:**
   - Usuario: ve sus propios cambios con detalle. Los cambios de otros usuarios pueden aparecer como avisos generales, sin nombres, identificaciones ni detalles de los cambios.
   - Administrador: ve la auditoría detallada del alcance que administra.
   - Superadministrador: ve la auditoría global detallada, incluidos usuarios e identificaciones.
6. **Buscador:** debe servir para los módulos a los que el usuario tenga permiso, permitir seleccionar en cuáles módulos buscar y reunir los filtros de listados y auditoría: fechas y horas, acciones, elementos, sedes, pisos, equipos, puertos, enlaces, resultados y rangos disponibles. Los filtros de usuario e identificación solo se muestran a roles autorizados.
7. **Datos de cuenta:** incluir nombre completo e identificación además del nombre de usuario y correo.

### Sincronización local

La implementación deberá utilizar almacenamiento local del navegador (IndexedDB) y una cola persistente de operaciones pendientes. Cada operación tendrá un identificador único para evitar duplicados al reintentar. Antes de aplicar un cambio sincronizado, el servidor comprobará la versión del registro para detectar conflictos. Ningún conflicto podrá sobrescribir silenciosamente el trabajo de otro usuario.

La interfaz debe distinguir claramente:
- Conectado y sincronizado.
- Sin conexión; cambios guardados localmente y pendientes.
- Sincronizando.
- Conflicto que requiere revisión.
- Error de sincronización.

La sincronización offline requiere pruebas específicas en los formularios y operaciones de escritura; almacenar páginas en caché por sí solo no cumple este requisito.

### Recuperación y respaldos

Se guardará una versión recuperable del estado anterior antes de las operaciones importantes, además de respaldos completos programados. Se respaldarán la base de datos y los archivos subidos. Se conservarán 15 días y se probará periódicamente la restauración.

La ubicación externa definitiva de los respaldos queda pendiente. Google Drive puede evaluarse como destino externo mediante su API, con cifrado previo; no debe utilizarse como base de datos ni como almacenamiento operativo compartido. Gmail no es un destino de respaldos.

### Objetivos operativos propuestos

- **RPO:** objetivo de cero pérdida de operaciones que el servidor ya confirmó. Los cambios aún locales y pendientes deben conservarse en el dispositivo hasta que el servidor confirme su recepción.
- **RTO:** objetivo inicial de recuperar el servicio en un máximo de 4 horas después de una falla, sujeto a pruebas y capacidad real de infraestructura.

El alojamiento externo y la selección del proveedor quedan aplazados. La etapa actual se trabaja en local con XAMPP; no se configurará ningún servicio de nube hasta decidirlo expresamente.

### Implementación por etapas

1. Unificar navegación y perfil de cuenta.
2. Completar auditoría por roles y buscador integrado con filtros.
3. Implementar versiones previas, respaldos de base de datos y archivos, retención y restauración auditada.
4. Implementar almacenamiento local, cola offline, reintentos y resolución de conflictos.
5. Probar desconexión, reconexión, duplicados, conflictos entre usuarios y restauración completa antes de considerar la función lista.

## Borrador de correo

**Asunto:** Propuesta de mejoras de auditoría y opciones de respaldo para NetMap

Hola,

Quisiera proponer mejoras para la auditoría de NetMap. En la topología, la velocidad debe dejar de aparecer sobre los enlaces y mantenerse únicamente en las tarjetas. La auditoría del superadministrador debería incluir, en una pestaña propia, las creaciones y modificaciones de cuentas, equipos, puertos y enlaces, con fecha, hora y usuario responsable, además de los inicios y cierres de sesión de todos.

La auditoría personal debería mostrar a cada usuario sus propias sesiones y cambios, notificaciones, su último inicio de sesión y un resumen general sencillo de cambios relevantes, por ejemplo, cambios en equipos de ciertas sedes y pisos. También propongo un buscador integrado que reúna los filtros y funciones de búsqueda ya disponibles en los listados con los criterios de auditoría, siempre respetando los permisos de cada rol.

Como iniciativa futura, necesitamos evaluar cómo centralizar o sincronizar la información entre computadoras, conservar respaldos y permitir recuperar versiones anteriores o la más reciente. Las alternativas incluyen respaldos periódicos en un servidor central, versiones previas a cada cambio y un historial completo basado en eventos. No solicito implementar ahora esta parte; primero quisiera revisar las opciones, los requisitos de recuperación y sus costos y riesgos.

Adjunto una propuesta inicial para revisar y acordar prioridades.

Saludos,

## Posible implementación por etapas

1. Acordar alcance, permisos y contenido de las pestañas de auditoría.
2. Definir los filtros que se integrarán al buscador y qué campos puede consultar cada rol.
3. Acordar la política de retención y recuperación de versiones.
4. Diseñar y probar respaldos automáticos, incluyendo una prueba de restauración.
5. Implementar versiones previas para las operaciones acordadas y registrar toda restauración.
6. Evaluar sincronización entre computadoras solo si el uso requiere copias locales o funcionamiento sin conexión.
