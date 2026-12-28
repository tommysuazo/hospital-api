# Avisos por WhatsApp para clientes

El cliente autoriza los avisos desde **Notificaciones** con el número de su perfil. Al cambiar el número, debe volver a autorizarlos. Los avisos se generan para eventos nuevos. El registro de envíos conserva el estado y la referencia de Meta.

## Plantillas en español

Crea estas plantillas de utilidad (`UTILITY`) en WhatsApp Manager con idioma `es`. Cada plantilla lleva un único cuerpo de texto. Respeta el orden de las variables al solicitar la aprobación.

| Nombre en Meta | Cuerpo de la plantilla | Variables de ejemplo |
| --- | --- | --- |
| `cmo_cita_confirmada` | Centro Médico Oriental. Tu cita del {{1}} está confirmada. Tu turno asignado es el {{2}}. | `15/01/2027`, `3` |
| `cmo_cita_reprogramada` | Centro Médico Oriental. Tu cita se reprogramó para el {{1}}. Tu nuevo turno es el {{2}}. | `18/01/2027`, `2` |
| `cmo_cita_cancelada` | Centro Médico Oriental. Tu cita del {{1}} fue cancelada. | `15/01/2027` |
| `cmo_resultado_disponible` | Centro Médico Oriental. Tienes un resultado disponible en tu cuenta. | — |

## Activación

1. Aplica las migraciones de Laravel con `php artisan migrate`.
2. Con las plantillas aprobadas, configura `WHATSAPP_GRAPH_VERSION` con una versión activa de Graph API (por ejemplo, `v27.0`), `WHATSAPP_PHONE_NUMBER_ID` con el identificador del número emisor y `WHATSAPP_ACCESS_TOKEN` con el token del emisor. Activa `WHATSAPP_NOTIFICATIONS_ENABLED=true`. Si la instalación usa caché de configuración, actualízala con `php artisan config:cache`.
3. Ejecuta el programador de Laravel. El comando `whatsapp:deliver` se ejecuta cada minuto mediante `schedule:run` en el servidor o `php artisan schedule:work` en desarrollo. También puedes ejecutar `php artisan whatsapp:deliver` para procesar los avisos pendientes en ese momento.

`accepted` significa que Meta aceptó el mensaje y devolvió su identificador. `failed` identifica un rechazo explícito. `skipped` indica que cambió la autorización o que el aviso dejó de corresponder al estado del registro. `uncertain` identifica una operación que pudo haber llegado a Meta, por ejemplo, si se interrumpió la conexión. Esos casos requieren revisión antes de reenviar. Un límite de tráfico de Meta aplaza el intento por cinco minutos.

[Inicio rápido de WhatsApp Business Platform](https://developers.facebook.com/documentation/business-messaging/whatsapp/overview) · [Política de mensajería de WhatsApp Business](https://whatsappbusiness.com/policy/)
