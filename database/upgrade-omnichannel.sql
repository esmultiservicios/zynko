
-- ZYNKO: script unificado de actualización (v031; MySQL 8 / MariaDB).
-- Seleccione la base de datos ZYNKO existente y realice un respaldo antes de ejecutar.
-- Las tablas nuevas se crean si no existen. La sección comercial reafirma los límites estándar de los planes.
-- No utilizar schema.sql para actualizar una instalación existente.
CREATE TABLE IF NOT EXISTS channel_event_receipts (
            channel_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NOT NULL,
            event_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY(channel_id,event_key), INDEX(tenant_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS channel_message_receipts (
            channel_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NOT NULL,
            provider_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            provider_id VARCHAR(512) NOT NULL, destination VARCHAR(190) NOT NULL DEFAULT '',
            message_id BIGINT UNSIGNED NOT NULL, delivery_status VARCHAR(20) NOT NULL DEFAULT 'sent',
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY(channel_id,provider_key), INDEX(tenant_id,message_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS channel_outbox (
            message_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
            conversation_id BIGINT UNSIGNED NOT NULL, channel_id BIGINT UNSIGNED NOT NULL,
            state VARCHAR(20) NOT NULL DEFAULT 'queued', attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, claimed_at DATETIME NULL,
            last_error VARCHAR(500) NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX(state,next_attempt_at), INDEX(tenant_id,channel_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS channel_pending_status (
            channel_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NOT NULL,
            provider_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            delivery_status VARCHAR(20) NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY(channel_id,provider_key), INDEX(tenant_id,updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Additional omnichannel tables. Existing data is not modified.
CREATE TABLE IF NOT EXISTS channel_verified_phones (
            phone VARCHAR(15) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, channel_id BIGINT UNSIGNED NOT NULL UNIQUE, tenant_id BIGINT UNSIGNED NOT NULL, verified_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(tenant_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS channel_media_assets (
            channel_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NOT NULL, asset_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            source_ciphertext TEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, cached_at DATETIME NULL, mime VARCHAR(190) NULL,
            PRIMARY KEY(channel_id,asset_key), INDEX(tenant_id,created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS channel_oauth_accounts (
            channel_id BIGINT UNSIGNED PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, provider VARCHAR(20) NOT NULL,
            refresh_ciphertext TEXT NULL, baseline_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, cursor_value VARCHAR(190) NULL,
            last_poll_at DATETIME NULL, next_poll_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, last_error VARCHAR(255) NULL,
            INDEX(provider,next_poll_at), INDEX(tenant_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS channel_template_events (
            channel_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NOT NULL, provider_template_id VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            template_name VARCHAR(160) NOT NULL, language VARCHAR(20) NULL, event_status VARCHAR(40) NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY(channel_id,provider_template_id), INDEX(tenant_id,updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS channel_structured_outbox (
    message_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
    channel_id BIGINT UNSIGNED NOT NULL, payload_json JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(tenant_id,channel_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Remitentes por propósito (Graph). Misma definición que schema.sql.
CREATE TABLE IF NOT EXISTS mail_sender_routes (tenant_id BIGINT UNSIGNED NOT NULL, purpose VARCHAR(24) NOT NULL, mailbox VARCHAR(190) NOT NULL, verified_at DATETIME NULL, PRIMARY KEY(tenant_id,purpose)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fase 2: contratos y activación asistida
CREATE TABLE IF NOT EXISTS commercial_document_versions (
 document_key VARCHAR(80) NOT NULL, version INT UNSIGNED NOT NULL, title VARCHAR(190) NOT NULL,
 content LONGTEXT NOT NULL, title_en VARCHAR(190) NULL, content_en LONGTEXT NULL, published_at DATETIME NOT NULL, PRIMARY KEY(document_key,version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS commercial_acceptances (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, context VARCHAR(30) NOT NULL, reference_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NULL, user_id BIGINT UNSIGNED NULL, documents_json JSON NOT NULL, plan_json JSON NULL,
 accepted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_commercial_acceptance(context,reference_id), INDEX(tenant_id,accepted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS commercial_services (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name_es VARCHAR(160) NOT NULL, name_en VARCHAR(160) NOT NULL,
 description_es VARCHAR(1000) NOT NULL, description_en VARCHAR(1000) NOT NULL, pricing_mode VARCHAR(20) NOT NULL DEFAULT 'quote',
 price DECIMAL(12,2) NULL, currency CHAR(3) NOT NULL DEFAULT 'USD', active TINYINT(1) NOT NULL DEFAULT 1,
 sort_order INT NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS channel_activation_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, requested_by BIGINT UNSIGNED NOT NULL,
 method VARCHAR(20) NOT NULL, phone VARCHAR(20) NULL, progress_json JSON NOT NULL, assistance TINYINT(1) NOT NULL DEFAULT 0,
 status VARCHAR(30) NOT NULL DEFAULT 'pending', assigned_to BIGINT UNSIGNED NULL, followup_at DATETIME NULL,
 channel_id BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX(tenant_id,status), INDEX(status,followup_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS channel_activation_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id BIGINT UNSIGNED NOT NULL, actor_id BIGINT UNSIGNED NOT NULL,
 status VARCHAR(30) NOT NULL, note VARCHAR(1000) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX(request_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS commercial_plan_copy (
 plan_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, summary_es VARCHAR(250) NOT NULL DEFAULT '', summary_en VARCHAR(250) NOT NULL DEFAULT '',
 note_es VARCHAR(1000) NOT NULL DEFAULT '', note_en VARCHAR(1000) NOT NULL DEFAULT '', translations_json JSON NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2.31.152: placeholder catalog entry, not an implemented connector.
-- The runtime migration zynkoUpgradeCommercialCatalog152 applies the commercial revision once,
-- including reconciliation of existing subscriptions. Keep application startup enabled after deployment.
INSERT IGNORE INTO channel_connector_catalog(code,name,icon_class,icon_style,description,connector_ready,visible,linkable,sort_order)
VALUES ('threads','Threads','fa-brands fa-threads','instagram','Canal previsto; requiere un conector real y autorización del proveedor.',0,1,0,80);

-- v028: traducciones en la misma revisión de los documentos legales.
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='legal_documents' AND COLUMN_NAME='title_en'), 'SELECT 1', 'ALTER TABLE `legal_documents` ADD COLUMN `title_en` VARCHAR(190) NULL AFTER `content`');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='legal_documents' AND COLUMN_NAME='content_en'), 'SELECT 1', 'ALTER TABLE `legal_documents` ADD COLUMN `content_en` LONGTEXT NULL AFTER `title_en`');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='commercial_document_versions' AND COLUMN_NAME='title_en'), 'SELECT 1', 'ALTER TABLE `commercial_document_versions` ADD COLUMN `title_en` VARCHAR(190) NULL AFTER `content`');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='commercial_document_versions' AND COLUMN_NAME='content_en'), 'SELECT 1', 'ALTER TABLE `commercial_document_versions` ADD COLUMN `content_en` LONGTEXT NULL AFTER `title_en`');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;

-- v028: política de conexiones configurable; max_channels mantiene el cupo reservado para Web Chat.
-- Respalde antes de actualizar. No se habilitan conectores ni se desconectan cuentas existentes.
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscription_plans' AND COLUMN_NAME='distinct_external_types'), 'SELECT 1', 'ALTER TABLE `subscription_plans` ADD COLUMN `distinct_external_types` TINYINT(1) NOT NULL DEFAULT 0 AFTER `max_channels`');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
START TRANSACTION;
INSERT IGNORE INTO system_settings(setting_key,setting_value) VALUES('commercial_plan_config_2_31_154','1');
SET @zynko_apply_plan_config_154 := ROW_COUNT();
UPDATE subscription_plans SET max_channels=CASE code WHEN 'free' THEN 1 WHEN 'starter' THEN 2 WHEN 'pro' THEN 3 WHEN 'business' THEN 5 ELSE max_channels END,distinct_external_types=1 WHERE @zynko_apply_plan_config_154=1 AND code IN ('free','starter','pro','business');
UPDATE subscription_plans SET max_channels=1,allowed_channels_json=JSON_ARRAY('webchat') WHERE @zynko_apply_plan_config_154=1 AND code='free';
UPDATE subscription_plans SET allowed_channels_json=JSON_ARRAY('webchat','whatsapp') WHERE @zynko_apply_plan_config_154=1 AND code='starter';
UPDATE subscription_plans SET allowed_channels_json=JSON_ARRAY('webchat','whatsapp','messenger','instagram') WHERE @zynko_apply_plan_config_154=1 AND code='pro';
UPDATE subscription_plans SET allowed_channels_json=JSON_ARRAY('webchat','whatsapp','messenger','instagram','telegram','email','threads','x') WHERE @zynko_apply_plan_config_154=1 AND code='business' AND (allowed_channels_json IS NULL OR JSON_LENGTH(allowed_channels_json)=0);
-- Eliminar únicamente los beneficios numéricos obsoletos conocidos; conservar los personalizados.
UPDATE subscription_plans SET features_json=JSON_REMOVE(features_json,JSON_UNQUOTE(JSON_SEARCH(features_json,'one','1 conexión externa: WhatsApp Business'))) WHERE @zynko_apply_plan_config_154=1 AND code IN ('starter','pro','business') AND JSON_SEARCH(features_json,'one','1 conexión externa: WhatsApp Business') IS NOT NULL;
UPDATE subscription_plans SET features_json=JSON_REMOVE(features_json,JSON_UNQUOTE(JSON_SEARCH(features_json,'one','Hasta 2 conexiones externas: elige entre WhatsApp, Messenger e Instagram'))) WHERE @zynko_apply_plan_config_154=1 AND code IN ('starter','pro','business') AND JSON_SEARCH(features_json,'one','Hasta 2 conexiones externas: elige entre WhatsApp, Messenger e Instagram') IS NOT NULL;
UPDATE subscription_plans SET features_json=JSON_REMOVE(features_json,JSON_UNQUOTE(JSON_SEARCH(features_json,'one','Capacidad de hasta 10 conexiones externas según canales habilitados'))) WHERE @zynko_apply_plan_config_154=1 AND code IN ('starter','pro','business') AND JSON_SEARCH(features_json,'one','Capacidad de hasta 10 conexiones externas según canales habilitados') IS NOT NULL;
UPDATE subscription_plans SET features_json=JSON_REMOVE(features_json,JSON_UNQUOTE(JSON_SEARCH(features_json,'one','Hasta 10 conexiones externas según canales habilitados'))) WHERE @zynko_apply_plan_config_154=1 AND code IN ('starter','pro','business') AND JSON_SEARCH(features_json,'one','Hasta 10 conexiones externas según canales habilitados') IS NOT NULL;
UPDATE subscription_plans SET features_json=JSON_REMOVE(features_json,JSON_UNQUOTE(JSON_SEARCH(features_json,'one','Capacidad de hasta 3 conexiones externas según canales habilitados'))) WHERE @zynko_apply_plan_config_154=1 AND code IN ('starter','pro','business') AND JSON_SEARCH(features_json,'one','Capacidad de hasta 3 conexiones externas según canales habilitados') IS NOT NULL;
UPDATE subscription_plans SET features_json=JSON_REMOVE(features_json,JSON_UNQUOTE(JSON_SEARCH(features_json,'one','Hasta 3 conexiones externas según canales habilitados'))) WHERE @zynko_apply_plan_config_154=1 AND code IN ('starter','pro','business') AND JSON_SEARCH(features_json,'one','Hasta 3 conexiones externas según canales habilitados') IS NOT NULL;
COMMIT;
SELECT code,name,monthly_price,max_channels-1 AS cupos_externos,distinct_external_types,allowed_channels_json FROM subscription_plans ORDER BY monthly_price;
SELECT code,visible,connector_ready,linkable FROM channel_connector_catalog ORDER BY sort_order;
-- Revisar cuentas heredadas por encima del nuevo cupo; no se desconectan automáticamente en esta actualización.
SELECT ts.tenant_id,sp.code,COUNT(ch.id) AS conexiones_externas,sp.max_channels-1 AS cupos FROM tenant_subscriptions ts JOIN subscription_plans sp ON sp.id=ts.plan_id JOIN channels ch ON ch.tenant_id=ts.tenant_id AND ch.type<>'webchat' AND ch.status<>'disconnected' WHERE sp.max_channels IS NOT NULL GROUP BY ts.tenant_id,sp.code,sp.max_channels HAVING COUNT(ch.id)>sp.max_channels-1;


-- Gestión departamental: las cuentas existentes conservan su configuración.
CREATE TABLE IF NOT EXISTS department_members (
 tenant_id BIGINT UNSIGNED NOT NULL,
 team_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 is_supervisor TINYINT(1) NOT NULL DEFAULT 0,
 max_active SMALLINT UNSIGNED NOT NULL DEFAULT 5,
 enabled TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,team_id,user_id),
 INDEX idx_dm_user(tenant_id,user_id),
 INDEX idx_dm_team(tenant_id,team_id,enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS department_routes (
 tenant_id BIGINT UNSIGNED NOT NULL,
 team_id BIGINT UNSIGNED NOT NULL,
 routing_mode ENUM('least_load','manual') NOT NULL DEFAULT 'least_load',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,team_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ZYNKO 2.31.155 — Plan API y registro separado de envíos (aditivo; no borra registros)
-- Compatibilidad: MySQL 8.x (local) y MariaDB 10.11+ (producción).
-- Cada ALTER / CREATE INDEX se ejecuta solamente cuando falta el objeto.
-- El mismo archivo se puede reejecutar sin duplicar columnas ni índices.
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='api_keys' AND COLUMN_NAME='channel_id'), 'SELECT 1', 'ALTER TABLE `api_keys` ADD COLUMN `channel_id` BIGINT UNSIGNED NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='api_keys' AND COLUMN_NAME='delivery_mode'), 'SELECT 1', "ALTER TABLE `api_keys` ADD COLUMN `delivery_mode` VARCHAR(20) NOT NULL DEFAULT 'inbox'");
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='conversations' AND COLUMN_NAME='api_only'), 'SELECT 1', 'ALTER TABLE `conversations` ADD COLUMN `api_only` TINYINT(1) NOT NULL DEFAULT 0');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='conversations' AND INDEX_NAME='idx_conv_api_visibility'), 'SELECT 1', 'CREATE INDEX `idx_conv_api_visibility` ON `conversations` (`tenant_id`,`api_only`)');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
CREATE TABLE IF NOT EXISTS api_message_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  api_key_id BIGINT UNSIGNED NOT NULL,
  channel_id BIGINT UNSIGNED NOT NULL,
  message_id BIGINT UNSIGNED NOT NULL,
  destination VARCHAR(80) NOT NULL,
  delivery_mode VARCHAR(20) NOT NULL DEFAULT 'independent',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_api_history_message(message_id),
  INDEX idx_api_history_tenant(tenant_id,created_at),
  INDEX idx_api_history_key(tenant_id,api_key_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO subscription_plans
  (code,name,monthly_price,currency,max_users,max_channels,distinct_external_types,max_webchat_sites,max_daily_chats,max_monthly_chats,allowed_channels_json,module_access_json,features_json,is_default_free,is_featured,is_available,availability_label,active)
SELECT 'api_only','ZYNKO API',0,'USD',1,1,1,0,NULL,NULL,
  JSON_ARRAY('whatsapp'),
  JSON_OBJECT('dashboard',1,'channels',1,'integrations',1,'api',1,'billing',1),
  JSON_ARRAY('API de WhatsApp individual y masiva','Vinculación de número propio','Claves API por canal','Historial de envíos independiente','Sin bandeja omnicanal'),
  0,0,0,'Próximamente',1
WHERE NOT EXISTS (SELECT 1 FROM subscription_plans WHERE code='api_only');

-- v035: Plan gratuito independiente del plan predeterminado; conserva precios existentes.
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscription_plans' AND COLUMN_NAME='is_free_plan'), 'SELECT 1', 'ALTER TABLE `subscription_plans` ADD COLUMN `is_free_plan` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_default_free`');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
UPDATE subscription_plans SET is_free_plan=1 WHERE is_default_free=1 AND is_free_plan=0;

-- r10: persistent activity in absolute seconds. Existing unknown values remain NULL.
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='user_sessions' AND COLUMN_NAME='last_active_epoch'), 'SELECT 1', 'ALTER TABLE user_sessions ADD COLUMN last_active_epoch BIGINT UNSIGNED NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;

-- ZYNKO 2.31.165: seguridad de cuenta y 2FA (migracion consolidada).
CREATE TABLE IF NOT EXISTS account_authenticators (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    secret_envelope VARBINARY(255) NOT NULL,
    last_step BIGINT UNSIGNED NOT NULL,
    enrolled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_account_authenticator_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS account_recovery_codes (
    user_id BIGINT UNSIGNED NOT NULL,
    digest BINARY(32) NOT NULL,
    consumed_at DATETIME NULL,
    PRIMARY KEY (user_id,digest),
    CONSTRAINT fk_account_recovery_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS account_security_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    tenant_id BIGINT UNSIGNED NULL,
    event VARCHAR(48) NOT NULL,
    outcome VARCHAR(16) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_account_security_user (user_id,id),
    INDEX idx_account_security_tenant (tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS account_auth_attempts (
    scope BINARY(32) PRIMARY KEY,
    window_number BIGINT UNSIGNED NOT NULL,
    attempts INT UNSIGNED NOT NULL,
    INDEX idx_account_attempts_window (window_number)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS account_security_policies (
    tenant_id BIGINT UNSIGNED PRIMARY KEY,
    required_roles JSON NOT NULL,
    CONSTRAINT fk_security_policy_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS account_security_recoveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    tenant_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    case_reference VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_security_recovery_user (user_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ZYNKO 2.31.165: gestion de incidencias (migracion consolidada).
CREATE TABLE IF NOT EXISTS incident_services (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    product VARCHAR(100) NOT NULL,
    name VARCHAR(100) NOT NULL,
    confirmed_state ENUM('unknown','operational','degraded','partial','outage','maintenance') NOT NULL DEFAULT 'unknown',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_incident_service_name(tenant_id,product,name),
    UNIQUE KEY uniq_incident_service_scope(tenant_id,id),
    CONSTRAINT fk_incident_service_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS service_incidents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    description TEXT NOT NULL,
    severity ENUM('info','low','medium','high','critical') NOT NULL,
    state ENUM('draft','investigating','confirmed','fixing','recovering','monitoring','resolved','closed') NOT NULL DEFAULT 'draft',
    owner_id BIGINT UNSIGNED NOT NULL,
    customer_message TEXT NOT NULL,
    resolution_message TEXT NOT NULL,
    cause TEXT NOT NULL,
    diagnosis TEXT NOT NULL,
    evidence TEXT NOT NULL,
    started_at DATETIME NOT NULL,
    resolved_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_incident_scope(tenant_id,id),
    INDEX idx_incident_state(tenant_id,state,started_at),
    CONSTRAINT fk_incident_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS service_incident_impacts (
    tenant_id BIGINT UNSIGNED NOT NULL,
    incident_id BIGINT UNSIGNED NOT NULL,
    service_id BIGINT UNSIGNED NOT NULL,
    impact ENUM('operational','degraded','partial','outage','maintenance') NOT NULL,
    PRIMARY KEY(tenant_id,incident_id,service_id),
    INDEX idx_incident_impact_service(tenant_id,service_id),
    CONSTRAINT fk_impact_incident FOREIGN KEY(tenant_id,incident_id) REFERENCES service_incidents(tenant_id,id),
    CONSTRAINT fk_impact_service FOREIGN KEY(tenant_id,service_id) REFERENCES incident_services(tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS service_incident_conversations (
    tenant_id BIGINT UNSIGNED NOT NULL,
    incident_id BIGINT UNSIGNED NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    source ENUM('manual','nivo') NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(tenant_id,incident_id,conversation_id),
    INDEX idx_incident_conversation_reverse(tenant_id,conversation_id),
    CONSTRAINT fk_incident_conversation_incident FOREIGN KEY(tenant_id,incident_id) REFERENCES service_incidents(tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS service_incident_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    incident_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    event VARCHAR(48) NOT NULL,
    details JSON NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_incident_history(tenant_id,incident_id,id),
    CONSTRAINT fk_history_incident FOREIGN KEY(tenant_id,incident_id) REFERENCES service_incidents(tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- r12: platform infrastructure monitors and bounded history.
CREATE TABLE IF NOT EXISTS infrastructure_monitors (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    tenant_id BIGINT UNSIGNED NOT NULL,
    owner_id BIGINT UNSIGNED NOT NULL,
    product VARCHAR(100) NOT NULL,
    label VARCHAR(100) NOT NULL,
    description VARCHAR(500) NOT NULL DEFAULT '',
    target_code VARCHAR(64) NOT NULL,
    method ENUM('GET','HEAD') NOT NULL DEFAULT 'GET',
    expected_http SMALLINT UNSIGNED NOT NULL DEFAULT 200,
    expected_text VARCHAR(160) NOT NULL DEFAULT '',
    interval_seconds INT UNSIGNED NOT NULL DEFAULT 60,
    timeout_ms INT UNSIGNED NOT NULL DEFAULT 1500,
    degradation_ms INT UNSIGNED NOT NULL DEFAULT 1000,
    failure_threshold TINYINT UNSIGNED NOT NULL DEFAULT 2,
    recovery_threshold TINYINT UNSIGNED NOT NULL DEFAULT 2,
    failures TINYINT UNSIGNED NOT NULL DEFAULT 0,
    successes TINYINT UNSIGNED NOT NULL DEFAULT 0,
    severity ENUM('info','low','medium','high','critical') NOT NULL DEFAULT 'high',
    recipients VARCHAR(600) NOT NULL DEFAULT '',
    maintenance_until DATETIME NULL,
    state VARCHAR(20) NOT NULL DEFAULT 'pending',
    enabled TINYINT NOT NULL DEFAULT 1,
    notify TINYINT NOT NULL DEFAULT 1,
    create_incident TINYINT NOT NULL DEFAULT 1,
    incident_id BIGINT UNSIGNED NULL,
    retired_at DATETIME NULL,
    next_check_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_monitor_due(tenant_id,enabled,next_check_at,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS infrastructure_monitor_results (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    monitor_id BIGINT UNSIGNED NOT NULL,
    tenant_id BIGINT UNSIGNED NOT NULL,
    state VARCHAR(20) NOT NULL,
    response_ms INT UNSIGNED NOT NULL,
    reason VARCHAR(80) NOT NULL,
    checked_at DATETIME NOT NULL,
    INDEX idx_monitor_history(tenant_id,monitor_id,checked_at,id),
    INDEX idx_monitor_expiry(tenant_id,checked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS infrastructure_agent_status (
    tenant_id BIGINT UNSIGNED NOT NULL,
    agent_code VARCHAR(64) NOT NULL,
    reported_epoch BIGINT UNSIGNED NOT NULL,
    received_at DATETIME NOT NULL,
    metrics_json JSON NOT NULL,
    PRIMARY KEY (tenant_id,agent_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- r12: monitor administration metadata and tenant catalogs.
CREATE TABLE IF NOT EXISTS infrastructure_monitor_catalog (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    tenant_id BIGINT UNSIGNED NOT NULL,
    kind ENUM('product','category','group') NOT NULL,
    name VARCHAR(100) NOT NULL,
    recipients VARCHAR(600) NOT NULL DEFAULT '',
    archived_at DATETIME NULL,
    UNIQUE KEY uq_infra_catalog_name(tenant_id,kind,name),
    KEY idx_infra_catalog_active(tenant_id,kind,archived_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitor_catalog' AND COLUMN_NAME='description'), 'SELECT 1', 'ALTER TABLE infrastructure_monitor_catalog ADD COLUMN description VARCHAR(500) NOT NULL DEFAULT ''''');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitor_catalog' AND COLUMN_NAME='enabled'), 'SELECT 1', 'ALTER TABLE infrastructure_monitor_catalog ADD COLUMN enabled TINYINT(1) NOT NULL DEFAULT 1');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitor_catalog' AND COLUMN_NAME='recipient_user_ids'), 'SELECT 1', 'ALTER TABLE infrastructure_monitor_catalog ADD COLUMN recipient_user_ids JSON NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitors' AND COLUMN_NAME='target_config'), 'SELECT 1', 'ALTER TABLE infrastructure_monitors ADD COLUMN target_config JSON NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitors' AND COLUMN_NAME='category_id'), 'SELECT 1', 'ALTER TABLE infrastructure_monitors ADD COLUMN category_id BIGINT UNSIGNED NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitors' AND COLUMN_NAME='group_id'), 'SELECT 1', 'ALTER TABLE infrastructure_monitors ADD COLUMN group_id BIGINT UNSIGNED NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitors' AND COLUMN_NAME='notify_down'), 'SELECT 1', 'ALTER TABLE infrastructure_monitors ADD COLUMN notify_down TINYINT NOT NULL DEFAULT 1');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitors' AND COLUMN_NAME='notify_degraded'), 'SELECT 1', 'ALTER TABLE infrastructure_monitors ADD COLUMN notify_degraded TINYINT NOT NULL DEFAULT 1');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitors' AND COLUMN_NAME='notify_up'), 'SELECT 1', 'ALTER TABLE infrastructure_monitors ADD COLUMN notify_up TINYINT NOT NULL DEFAULT 1');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitors' AND COLUMN_NAME='state_changed_at'), 'SELECT 1', 'ALTER TABLE infrastructure_monitors ADD COLUMN state_changed_at DATETIME NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;

-- r12: aggregate authorized webhook diagnostics without retaining private payloads.
CREATE TABLE IF NOT EXISTS channel_webhook_health (
    tenant_id BIGINT UNSIGNED NOT NULL,
    channel_id BIGINT UNSIGNED NOT NULL,
    last_received_at DATETIME NOT NULL,
    last_processed_at DATETIME NULL,
    last_http SMALLINT UNSIGNED NOT NULL,
    last_reason VARCHAR(48) NOT NULL,
    accepted_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    skipped_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    rejected_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY(tenant_id,channel_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- r12: recognized browsers use independent random tokens, never login credentials.
CREATE TABLE IF NOT EXISTS account_recognized_devices (
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (user_id,token_hash),
    INDEX idx_recognized_expiry(expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- r12: monitored state transitions leave a durable, deduplicated notification.
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='infrastructure_monitors' AND COLUMN_NAME='incident_alerts'), 'SELECT 1', 'ALTER TABLE infrastructure_monitors ADD COLUMN incident_alerts JSON NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;

CREATE TABLE IF NOT EXISTS infrastructure_monitor_mail (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    monitor_id BIGINT UNSIGNED NOT NULL,
    result_id BIGINT UNSIGNED NOT NULL,
    recipient VARCHAR(190) NOT NULL,
    payload_json JSON NOT NULL,
    state ENUM('queued','sending','accepted','failed','uncertain') NOT NULL DEFAULT 'queued',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME NOT NULL,
    claimed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_infra_transition_recipient(tenant_id,monitor_id,result_id,recipient),
    KEY idx_infra_mail_due(tenant_id,state,next_attempt_at,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- NIVO Flow Builder: draft, immutable versions, channel routing and durable execution.
CREATE TABLE IF NOT EXISTS nivo_flows (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    draft_json JSON NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    archived_at DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_nivo_flow_tenant (tenant_id,id),
    KEY idx_nivo_flow_list (tenant_id,archived_at,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nivo_flow_versions (
    tenant_id BIGINT UNSIGNED NOT NULL,
    flow_id BIGINT UNSIGNED NOT NULL,
    number INT UNSIGNED NOT NULL,
    graph_json JSON NOT NULL,
    published_by BIGINT UNSIGNED NOT NULL,
    published_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id,flow_id,number),
    CONSTRAINT fk_nivo_version_flow FOREIGN KEY (tenant_id,flow_id) REFERENCES nivo_flows (tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nivo_flow_channels (
    tenant_id BIGINT UNSIGNED NOT NULL,
    channel_id BIGINT UNSIGNED NOT NULL,
    flow_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    PRIMARY KEY (tenant_id,channel_id),
    KEY idx_nivo_flow_channel_version (tenant_id,flow_id,version),
    CONSTRAINT fk_nivo_channel_version FOREIGN KEY (tenant_id,flow_id,version) REFERENCES nivo_flow_versions (tenant_id,flow_id,number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nivo_flow_runs (
    tenant_id BIGINT UNSIGNED NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    flow_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    node_id VARCHAR(36) NULL,
    variables_json JSON NOT NULL,
    state ENUM('waiting','completed','handoff','limited') NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id,conversation_id),
    KEY idx_nivo_run_version (tenant_id,flow_id,version),
    CONSTRAINT fk_nivo_run_version FOREIGN KEY (tenant_id,flow_id,version) REFERENCES nivo_flow_versions (tenant_id,flow_id,number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nivo_flow_turns (
    tenant_id BIGINT UNSIGNED NOT NULL,
    message_id BIGINT UNSIGNED NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    flow_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    day DATE NOT NULL,
    steps SMALLINT UNSIGNED NOT NULL,
    outcome ENUM('waiting','completed','handoff','limited') NOT NULL,
    trace_json JSON NOT NULL,
    PRIMARY KEY (tenant_id,message_id),
    KEY idx_nivo_flow_turn_history (tenant_id,flow_id,message_id),
    KEY idx_nivo_turn_version (tenant_id,flow_id,version),
    CONSTRAINT fk_nivo_turn_version FOREIGN KEY (tenant_id,flow_id,version) REFERENCES nivo_flow_versions (tenant_id,flow_id,number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nivo_flow_usage (
    tenant_id BIGINT UNSIGNED NOT NULL,
    flow_id BIGINT UNSIGNED NOT NULL,
    day DATE NOT NULL,
    turns INT UNSIGNED NOT NULL DEFAULT 0,
    steps INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (tenant_id,flow_id,day),
    CONSTRAINT fk_nivo_usage_flow FOREIGN KEY (tenant_id,flow_id) REFERENCES nivo_flows (tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nivo_flow_jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id BIGINT UNSIGNED NOT NULL,
    api_key_id BIGINT UNSIGNED NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    message_id BIGINT UNSIGNED NOT NULL,
    node_id VARCHAR(36) NOT NULL,
    input_text VARCHAR(2000) NOT NULL,
    result_text VARCHAR(2000) NULL,
    status ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_nivo_api_turn (tenant_id,message_id,node_id),
    KEY idx_nivo_api_inbox (tenant_id,api_key_id,status,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Recuperación de cuentas por digest y vencimiento.
CREATE TABLE IF NOT EXISTS password_reset_tokens (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, used_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(token_hash), INDEX(user_id,expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conserva los identificadores y las conversaciones actuales de los visitantes.
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='webchat_visitors' AND COLUMN_NAME='token_expires_at'),
 'SELECT 1','ALTER TABLE webchat_visitors ADD COLUMN token_expires_at DATETIME NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='webchat_visitors' AND COLUMN_NAME='token_rotated_at'),
 'SELECT 1','ALTER TABLE webchat_visitors ADD COLUMN token_rotated_at DATETIME NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='webchat_visitors' AND COLUMN_NAME='token_generation'),
 'SELECT 1','ALTER TABLE webchat_visitors ADD COLUMN token_generation BIGINT UNSIGNED NOT NULL DEFAULT 0');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='webchat_visitors' AND COLUMN_NAME='previous_token_digest'),
 'SELECT 1','ALTER TABLE webchat_visitors ADD COLUMN previous_token_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='webchat_visitors' AND COLUMN_NAME='previous_token_until'),
 'SELECT 1','ALTER TABLE webchat_visitors ADD COLUMN previous_token_until DATETIME NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='webchat_visitors' AND INDEX_NAME='idx_webchat_previous_digest'),
 'SELECT 1','ALTER TABLE webchat_visitors ADD INDEX idx_webchat_previous_digest(previous_token_digest)');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;
UPDATE webchat_visitors SET visitor_token=SHA2(visitor_token,256),token_expires_at=UTC_TIMESTAMP()+INTERVAL 30 DAY
WHERE token_expires_at IS NULL;

-- Los valores cifrados pueden ocupar más que sus valores originales.
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='system_settings' AND COLUMN_NAME='setting_value' AND DATA_TYPE='varchar'),
 'ALTER TABLE system_settings MODIFY setting_value TEXT NOT NULL','SELECT 1');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;

-- Garantiza los perfiles y eventos para instalaciones que no inicializaron Llamadas.
CREATE TABLE IF NOT EXISTS whatsapp_ai_call_profiles (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(160) NOT NULL, channel_id BIGINT UNSIGNED NULL, enabled TINYINT(1) NOT NULL DEFAULT 0, provider VARCHAR(80) NOT NULL DEFAULT 'meta', voice_name VARCHAR(120) NULL, system_prompt TEXT NULL, handoff_enabled TINYINT(1) NOT NULL DEFAULT 1, settings_json JSON NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_ai_calls_tenant(tenant_id,enabled)
);
CREATE TABLE IF NOT EXISTS whatsapp_ai_calls (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, profile_id BIGINT UNSIGNED NOT NULL, channel_id BIGINT UNSIGNED NOT NULL, external_call_id VARCHAR(190) NULL, caller VARCHAR(190) NULL, status ENUM('ringing','answered','completed','failed','rejected') NOT NULL DEFAULT 'ringing', event_json JSON NULL, started_at DATETIME NULL, answered_at DATETIME NULL, ended_at DATETIME NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_ai_call_external(tenant_id,external_call_id), INDEX idx_ai_call_status(tenant_id,status,updated_at)
);

-- Historial operativo de lotes autenticados. Solo clasificaciones y contadores.
CREATE TABLE IF NOT EXISTS channel_webhook_batches (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    channel_id BIGINT UNSIGNED NOT NULL,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    http_status SMALLINT UNSIGNED NOT NULL,
    reason VARCHAR(48) NOT NULL,
    details_json JSON NOT NULL,
    INDEX idx_webhook_batch_channel(tenant_id,channel_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Preguntas de satisfacción opcionales por instalación.
SET @zynko_ddl = IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='webchat_installations' AND COLUMN_NAME='survey_questions'),
 'SELECT 1','ALTER TABLE webchat_installations ADD COLUMN survey_questions JSON NULL');
PREPARE zynko_stmt FROM @zynko_ddl;
EXECUTE zynko_stmt;
DEALLOCATE PREPARE zynko_stmt;


-- Actividad 18. Registros administrativos independientes de las credenciales y contratos existentes.
CREATE TABLE IF NOT EXISTS integration_catalog_availability (
  product_code VARCHAR(32) PRIMARY KEY,
  enabled TINYINT(1) NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_integration_connections (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  product_code VARCHAR(32) NOT NULL,
  installation_ref VARCHAR(120) NOT NULL,
  label VARCHAR(120) NOT NULL,
  api_key_id BIGINT UNSIGNED NULL,
  credentials_ciphertext TEXT NULL,
  operations_json JSON NOT NULL,
  status ENUM('disabled','enabled','revoked','deleted') NOT NULL DEFAULT 'disabled',
  verified_at DATETIME NULL,
  test_result VARCHAR(40) NULL,
  revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
  updated_by BIGINT UNSIGNED NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_integration_installation (tenant_id,product_code,installation_ref),
  KEY ix_integration_key (tenant_id,api_key_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
