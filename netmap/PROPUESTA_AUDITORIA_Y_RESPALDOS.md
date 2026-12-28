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

## Recomendación inicial

Evaluar primero la **opción B**: servidor central como fuente única de información, auditoría consistente y versiones recuperables antes de las operaciones seleccionadas. Complementarla con respaldos programados independientes y verificados. Así se evita empezar con sincronización de copias locales y sus conflictos, pero se conserva una ruta de crecimiento.

La opción C puede considerarse más adelante si se confirma que se necesita reconstruir cualquier estado a partir de un historial exhaustivo. La opción D solo debería abordarse si el trabajo sin conexión es imprescindible.

## Decisiones que conviene cerrar antes de implementar los respaldos

1. ¿Se necesita trabajar sin conexión o todas las computadoras tendrán acceso al servidor?
2. ¿La recuperación debe aplicarse a un registro individual, a un conjunto de cambios o a toda la aplicación?
3. ¿Qué entidades y archivos deben quedar versionados?
4. ¿Cuánto tiempo se conservarán las versiones y quién podrá restaurarlas?
5. ¿Una restauración requerirá aprobación y deberá quedar registrada como una nueva acción?
6. ¿Qué objetivo de pérdida máxima de datos y tiempo de recuperación se considera aceptable?
7. ¿Dónde se guardarán copias independientes del servidor y cómo se comprobará periódicamente que pueden restaurarse?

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
