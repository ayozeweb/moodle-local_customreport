# Servicio web de seguimiento (Anexo V.A)

Endpoint: `/local/customreport/ws/seguimiento.php` (POST SOAP 1.1 document/literal; `GET ?wsdl` devuelve el WSDL). Exige HTTPS (ajuste `ws_allowhttp` solo para desarrollo). Autenticación WS-Security UsernameToken con `wsse:PasswordText`; las credenciales se crean en *Servicio web de seguimiento* (`wsadmin.php`).

## Origen del WSDL
`docs/normativa/ProveedorCentroTFWS.wsdl` es en realidad una página HTML de GitHub guardada (vista de `studiolxd/moodle-local_sepe`, GPL). El WSDL real se recuperó de ella sin cambios y está en `ws/ProveedorCentroTFWS.wsdl`; los esquemas están en `ws/schema/`. El original de `docs/normativa/` no se ha modificado.

## Desviaciones documentadas
- Los patrones del WSDL usan `^…$`, que en XSD son literales y rechazarían cualquier URL, teléfono o correo válido. `ws/schema/entsal.xsd` es una copia con esos anclajes retirados.
- Los nombres reales son `CODIGO_RETORNO` y `RESPUESTA_*` (el texto del modelo de datos habla de `<codigoRetorno>`). Se sigue el WSDL.
- `ETIQUETA_ERROR` se rellena a 250 caracteres (facet `length` del WSDL).
- Códigos: -2 servicio desactivado; -1 error inesperado (sin centro, acción en seguimiento no eliminable); 0 correcto; 1 centro con acciones / acción existente / inexistente; 2 parámetro erróneo (tag en `ETIQUETA_ERROR`).
- `obtenerListaAcciones` devuelve las acciones iniciadas (situación 30/40 o fecha de inicio pasada).
- `eliminarAccion` solo se permite antes del inicio (acciones de prueba) o 30 días naturales después del fin.
- Tutores, uso, participantes y resultados se informan desde el inicio y solo cuando un gestor confirma en `wsadmin.php` la acción de Moodle que corresponde. El código igual solo sirve de sugerencia: quien llama elige el código y las fechas, así que no puede bastar para recibir datos personales.
- Franjas horarias: mañana 7–15, tarde 15–23, noche 23–7 (hora del servidor), redondeo de horas con 0,5 hacia abajo. Puntuación final nunca inferior a 5 ni a la prueba final (MD B12.1.4.6.3).

## Separación entre administraciones
Los datos del centro y las acciones recibidas pertenecen a la administración de la credencial (`authority`). Una administración no ve, no lista y no borra lo de otra: recibe la misma respuesta que si no existiera. Dos administraciones pueden usar el mismo código de acción.

- Varias credenciales con el mismo nombre de administración comparten sus acciones; cambiar de usuario no obliga a recrearlas.
- Una acción sin administración no la recibe nadie hasta que un gestor la asigna. Al actualizar desde una versión anterior solo se asignan solas si había una única administración con credenciales.
- Cada credencial admite una lista de direcciones o redes desde las que puede usarse (IPv4 e IPv6). Desde otra dirección la respuesta es la de una contraseña errónea.

## Registro de peticiones
- **Con autenticación correcta**: petición y respuesta completas, con las contraseñas sustituidas sobre el XML ya interpretado. Se guardan en UTF-8 aunque lleguen en otra codificación.
- **Rechazadas**: solo fecha, dirección, usuario, operación y resultado, con un máximo por hora de 60 por dirección y 1000 en total. Nunca el contenido, porque puede llevar una contraseña y cualquiera puede enviarlo.
- **Servicio desactivado**: responde -2 y no registra nada.
- Se rechaza cualquier petición con DTD, en cualquier codificación.

## Límite de autenticaciones fallidas
Implementado en `classes/sepe/throttle.php` (tabla `local_customreport_wsthrottle`). Hay dos contadores:

| Contador | Ajuste | Por defecto | Qué bloquea |
|---|---|---|---|
| Dirección IP + usuario | `ws_lockoutthreshold` | 5 fallos | Ese usuario, solo desde esa dirección |
| Dirección IP | `ws_lockoutipthreshold` | 20 fallos | Cualquier usuario desde esa dirección |

Los fallos se cuentan dentro de `ws_lockoutwindow` (15 min desde el primero) y el bloqueo dura `ws_lockoutduration` (15 min). Un límite a 0 lo desactiva.

### Decisión: nunca se bloquea un usuario por sí solo
El nombre de usuario de la administración no es secreto. Si los fallos se sumaran por usuario desde cualquier dirección, un tercero podría dejar fuera al SEPE o al SCE con solo equivocarse a propósito. Por eso todo bloqueo está ligado a la dirección de origen, y la administración sigue entrando desde la suya.

- **Riesgo aceptado**: un ataque repartido entre muchas direcciones dispone de los intentos de cada una. Lo compensan la longitud mínima de la contraseña (12 caracteres, en `wsadmin.php`) y su hash lento; conviene usar una contraseña aleatoria larga.
- **Dirección compartida**: quien salga a Internet por la misma dirección que la administración sí podría bloquearla. `ws_trustedips` admite direcciones o redes IPv4 que nunca se bloquean. A cambio, los intentos desde ellas no tienen límite: indique solo direcciones fijas confirmadas por la administración.
- **Proxy inverso**: Moodle debe obtener la dirección real del cliente (`getremoteaddrconf` y `reverseproxyignore`). Si no, todos los clientes comparten la del proxy y se bloquean a la vez. Si se confía en una cabecera que el proxy no controla, el cliente puede falsear su dirección.

### Comportamiento
- Durante el bloqueo se responde el mismo SOAP Fault `wsse:FailedAuthentication` (HTTP 500) que con una contraseña errónea, aunque la contraseña sea correcta. Los códigos de retorno del WSDL y las respuestas a peticiones válidas no cambian.
- Los intentos durante el bloqueo no cuentan ni lo alargan: un cliente mal configurado que reintenta se recupera al terminar.
- Un acceso correcto borra el contador de dirección + usuario, pero no el de la dirección, para que una credencial válida no sirva para reiniciarlo.
- Las peticiones sin usuario, sin contraseña o con otro tipo de contraseña se rechazan sin contar, porque no prueban ninguna contraseña.
- Las direcciones IPv6 se cuentan por red /64, que suele pertenecer entera a un solo cliente.
- Las peticiones simultáneas se cuentan todas, pero las que ya estaban en curso al alcanzar el límite terminan de comprobarse.
- `wsadmin.php` muestra los bloqueos activos y permite levantarlos. Cambiar la contraseña de un usuario levanta los suyos.

### Datos guardados
Dirección (o red /64), usuario probado, número de fallos y fin del bloqueo; nunca la contraseña. La tarea diaria `purge_deferred` borra los contadores sin efecto, así que con los valores por defecto duran poco más de un día. La tabla está declarada en el registro de privacidad. Aparte, el registro de peticiones conserva la dirección durante `logretentiondays`.
