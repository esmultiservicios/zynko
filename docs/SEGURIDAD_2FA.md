# Verificación en dos pasos · Two-step verification

## Uso de la cuenta

1. En **Mi cuenta → Seguridad → Verificación en dos pasos**, confirma tu contraseña y vincula el autenticador existente con Google Authenticator o Microsoft Authenticator. Ambas aplicaciones usan el mismo estándar TOTP. Guarda los códigos de recuperación de un solo uso.
2. En **Administrar métodos → Configurar WhatsApp**, confirma tu contraseña y el código de tu autenticador. Introduce tu número internacional, autoriza el envío de códigos y verifica el mensaje recibido. Si cambias el número, el anterior se conserva hasta confirmar el nuevo.
3. En **Método preferido** elige tu aplicación o WhatsApp y confirma con contraseña y TOTP. En el siguiente acceso, si eliges WhatsApp, pulsa **Enviar código**. ZYNKO muestra solo los últimos cuatro dígitos. Espera 60 segundos para reenviar. El último código invalida al anterior.
4. Si falla el envío, elige **Utilizar otro método de verificación** y usa la aplicación o un código de recuperación previamente emitido. Si perdiste ambos, solicita la recuperación administrativa documentada. El restablecimiento administrativo revoca las sesiones y exige vincular de nuevo el autenticador.

## Account workflow

1. In **My account → Security → Two-step verification**, confirm your password and pair Google Authenticator or Microsoft Authenticator with the existing authenticator. Both follow the same TOTP standard. Store the single-use recovery codes.
2. Under **Manage methods → Set up WhatsApp**, confirm your password and authenticator code. Enter your international number, authorize code delivery and verify the received code. When changing a number, the old one remains registered until the new one is verified.
3. Under **Preferred method**, choose your app or WhatsApp and confirm with your password and TOTP. At the next sign-in, select **Send code** if WhatsApp is preferred. ZYNKO displays only the last four digits. Wait 60 seconds to resend. The latest code invalidates the previous one.
4. If delivery fails, select **Use another verification method** and provide an authenticator code or previously issued recovery code. If neither is available, follow the documented administrative recovery process. An administrative reset revokes sessions and requires pairing a new authenticator.

## Provisionamiento privado · Private provisioning

Configure una línea **WhatsApp Cloud API** de la empresa en estado conectado, con token válido y permisos para consultar plantillas de su WABA y enviar mensajes. Use una plantilla **Authentication**, **Approved**, con botón **Copiar código**, sin variables adicionales y con vigencia anunciada de cinco minutos. La consulta usa el nombre y compara el identificador exacto en la WABA. ZYNKO comprueba la autorización antes de solicitar el envío. La aceptación por el proveedor y la confirmación del número se registran como estados distintos.

Configure a connected **WhatsApp Cloud API** number for the company, with a valid token and permissions to list the WABA's templates and send messages. Use an **Approved Authentication** template with a **Copy code** button, no additional variables and a displayed five-minute expiry. ZYNKO looks up the template by name and verifies the exact ID in the WABA. Provider acceptance and number verification are distinct states.

En el archivo de configuración externo, declare `ZYNKO_WHATSAPP_2FA_<tenant_id>` como JSON en una línea. Ejemplo ilustrativo, con un ID numérico de plantilla en formato de cadena.

```ini
ZYNKO_WHATSAPP_2FA_42={"company":"UUID_DE_LA_EMPRESA","channel":123,"template":"456","name":"zynko_codigo_seguridad","roles":["owner","admin"]}
```

Use the tenant ID in the setting name and its UUID in `company`. The `channel` is the internal channel ID for the same tenant. Omit the setting to disable WhatsApp for that tenant. Limit `roles` to authorized roles. Keep the existing `ZYNKO_TOTP_KEY` and any previous key. Regular TOTP and recovery continue under the configured security policy. The WhatsApp factor uses Cloud API with no QR bridges or Coexistence integration.

## Operación y publicación · Operations and release

- El OTP se genera criptográficamente y se conserva solo como HMAC hasta su consumo, invalidación o vencimiento. Caduca a los cinco minutos como máximo, dentro de la sesión o del desafío principal vigente. Los límites abarcan cuenta, sesión e IP. El número se cifra y se vincula a empresa y usuario. Los mensajes y códigos de 2FA quedan fuera de Bandeja.
- OTPs are generated cryptographically and kept only as a keyed digest until consumption, invalidation or expiration. Their validity is capped at five minutes and remains bound to the active sign-in or setup challenge. Rate limits apply to the account, session and IP. Phone numbers are encrypted and bound to company and user. Authentication codes and messages stay out of Inbox.
- El Service Monitor elimina en lotes los desafíos vencidos y contadores con más de 24 horas. El consumo o la invalidación borran el HMAC y el destino temporal inmediatamente. Conserve la auditoría conforme a la política vigente. Revise los eventos de seguridad ante fallos, sin copiar los códigos ni los números completos al diagnóstico.
- Service Monitor removes expired challenges and rate-limit counters older than 24 hours in batches. Consumption or invalidation clears the digest and the temporary destination immediately. Retain audit records under the existing policy. Review security events when troubleshooting and omit all codes and full numbers from diagnostic material.
- Durante mantenimiento, aplique `database/upgrade-omnichannel.sql` antes de activar el código y ejecute `php bin/security-preflight.php` en el candidato. Mantenga el Cron existente de `bin/service-monitor.php`. Publique las guías bilingües únicamente para las empresas autorizadas. Compruebe TOTP y recuperación antes de autorizar una prueba real de WhatsApp.
- During maintenance, apply `database/upgrade-omnichannel.sql` before activating the code and run `php bin/security-preflight.php` against the candidate. Keep the existing `bin/service-monitor.php` schedule. Publish bilingual guides only for authorized companies. Verify TOTP and recovery before authorizing a real WhatsApp test.

[Plantilla de autenticación con botón Copiar código, colección oficial de Meta](https://www.postman.com/meta/whatsapp-business-platform/request/6vkv46u/create-authentication-template-w-otp-copy-code-button)
