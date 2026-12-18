CREATE DATABASE IF NOT EXISTS zynko CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE zynko;

CREATE TABLE tenants (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, uuid CHAR(36) NOT NULL UNIQUE, name VARCHAR(160) NOT NULL, business_id VARCHAR(80) NULL, contact_phone VARCHAR(50) NULL, registration_source VARCHAR(30) NULL, slug VARCHAR(120) NOT NULL UNIQUE, status ENUM('trial','active','past_due','suspended','closed') NOT NULL DEFAULT 'trial', plan_id BIGINT UNSIGNED NULL, logo_path VARCHAR(255), logo_dark_path VARCHAR(255), favicon_path VARCHAR(255), primary_color VARCHAR(20) DEFAULT '#0F766E', secondary_color VARCHAR(20) DEFAULT '#0F172A', timezone VARCHAR(64) NOT NULL DEFAULT 'America/Tegucigalpa', locale ENUM('es','en') NOT NULL DEFAULT 'es', bot_name VARCHAR(100) NOT NULL DEFAULT 'NIVO', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP);
CREATE TABLE users (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, uuid CHAR(36) NOT NULL UNIQUE, name VARCHAR(160) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, email_verified_at DATETIME NULL, avatar_path VARCHAR(500) NULL, password_hash VARCHAR(255) NOT NULL, locale ENUM('es','en') NOT NULL DEFAULT 'es', status ENUM('invited','active','disabled') NOT NULL DEFAULT 'active', mfa_enabled TINYINT(1) NOT NULL DEFAULT 0, last_login_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP);
CREATE TABLE teams (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, uuid CHAR(36) NOT NULL UNIQUE, name VARCHAR(100) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, INDEX(tenant_id));
CREATE TABLE tenant_users (tenant_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, role_code VARCHAR(40) NOT NULL DEFAULT 'agent', team_id BIGINT UNSIGNED NULL, is_owner TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY(tenant_id,user_id), INDEX(team_id));
CREATE TABLE roles (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NULL, code VARCHAR(40) NOT NULL, name VARCHAR(80) NOT NULL, permissions_json JSON NOT NULL, UNIQUE KEY uq_role(tenant_id,code));
CREATE TABLE plans (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(50) NOT NULL UNIQUE, name VARCHAR(100) NOT NULL, monthly_price DECIMAL(12,2) NOT NULL DEFAULT 0, currency CHAR(3) NOT NULL DEFAULT 'HNL', max_users INT NULL, max_channels INT NULL,
 distinct_external_types TINYINT(1) NOT NULL DEFAULT 0, features_json JSON NULL, active TINYINT(1) NOT NULL DEFAULT 1);
CREATE TABLE subscriptions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, plan_id BIGINT UNSIGNED NOT NULL, status ENUM('trial','active','past_due','suspended','cancelled') NOT NULL DEFAULT 'trial', starts_at DATETIME NOT NULL, renews_at DATETIME NULL, grace_until DATETIME NULL, monthly_amount DECIMAL(12,2) NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'HNL', notes VARCHAR(500), INDEX(tenant_id,status));

CREATE TABLE channel_connector_catalog (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(50) NOT NULL UNIQUE,
 name VARCHAR(120) NOT NULL,
 icon_class VARCHAR(120) NOT NULL,
 icon_style VARCHAR(50) NOT NULL,
 description VARCHAR(500) NULL,
 connector_ready TINYINT(1) NOT NULL DEFAULT 0,
 visible TINYINT(1) NOT NULL DEFAULT 1,
 linkable TINYINT(1) NOT NULL DEFAULT 0,
 sort_order INT NOT NULL DEFAULT 100,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT INTO channel_connector_catalog(code,name,icon_class,icon_style,description,connector_ready,visible,linkable,sort_order) VALUES
('whatsapp','WhatsApp Business','fa-brands fa-whatsapp','whatsapp','Mensajes, multimedia, documentos y atención en tiempo real.',1,1,1,10),
('messenger','Messenger','fa-brands fa-facebook-messenger','messenger','Conversaciones de páginas de Facebook conectadas a la empresa.',1,1,0,20),
('instagram','Instagram Messaging','fa-brands fa-instagram','instagram','Mensajes de Instagram mediante la autorización oficial de Meta.',1,1,0,30),
('webchat','NIVO Web Chat','fa-solid fa-message','webchat','Chat inteligente propio de ZYNKO para instalar en sitios y portales.',1,1,1,40),
('telegram','Telegram','fa-brands fa-telegram','telegram','Mensajería mediante bots y API oficial de Telegram.',1,1,0,50),
('email','Correo','fa-solid fa-envelope','email','Centraliza conversaciones recibidas por correo electrónico.',1,1,0,60),
('x','X / Twitter','fa-brands fa-x-twitter','webchat','Mensajes directos mediante OAuth y API de X.',1,0,0,70),
('threads','Threads','fa-brands fa-threads','instagram','Canal previsto; requiere un conector real y autorización del proveedor.',0,1,0,80);

CREATE TABLE tenant_channel_entitlements (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, channel_type VARCHAR(50) NOT NULL, enabled TINYINT(1) NOT NULL DEFAULT 0, monthly_amount DECIMAL(12,2) NOT NULL DEFAULT 0, UNIQUE KEY uq_entitlement(tenant_id,channel_type));
CREATE TABLE channels (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, uuid CHAR(36) NOT NULL UNIQUE, type VARCHAR(50) NOT NULL, name VARCHAR(120) NOT NULL, external_account_id VARCHAR(190), external_phone_id VARCHAR(190), display_address VARCHAR(190), token_ciphertext TEXT, token_expires_at DATETIME NULL, status ENUM('pending','connected','warning','disconnected') NOT NULL DEFAULT 'pending', settings_json JSON NULL, last_event_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(tenant_id,type,status));
CREATE TABLE contacts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, uuid CHAR(36) NOT NULL UNIQUE, name VARCHAR(160), phone VARCHAR(40), email VARCHAR(190), avatar_url VARCHAR(500), custom_fields JSON NULL, commercial_archived_at DATETIME NULL, commercial_revision INT UNSIGNED NOT NULL DEFAULT 1, commercial_request_key CHAR(32) CHARACTER SET ascii NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_commercial_contact_request(tenant_id,commercial_request_key), INDEX idx_commercial_directory(tenant_id,commercial_archived_at,id), INDEX(tenant_id,phone), INDEX(tenant_id,email));
CREATE TABLE contact_identities (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, contact_id BIGINT UNSIGNED NOT NULL, channel_id BIGINT UNSIGNED NOT NULL, external_id VARCHAR(190) NOT NULL, profile_json JSON NULL, UNIQUE KEY uq_identity(channel_id,external_id));
CREATE TABLE contact_external_refs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, contact_id BIGINT UNSIGNED NOT NULL, external_system VARCHAR(80) NOT NULL, external_id VARCHAR(190) NOT NULL, UNIQUE KEY uq_ext(tenant_id,external_system,external_id));
CREATE TABLE conversations (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, uuid CHAR(36) NOT NULL UNIQUE, channel_id BIGINT UNSIGNED NOT NULL, contact_id BIGINT UNSIGNED NOT NULL, assigned_user_id BIGINT UNSIGNED NULL, team_id BIGINT UNSIGNED NULL, status ENUM('open','pending','resolved','closed') NOT NULL DEFAULT 'open', priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal', unread_count INT NOT NULL DEFAULT 0, last_message_at DATETIME NULL, archived_at DATETIME NULL, deleted_at DATETIME NULL, deleted_by BIGINT UNSIGNED NULL, api_only TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX idx_inbox_scope(tenant_id,api_only,deleted_at,archived_at,id,status,channel_id,contact_id,last_message_at,created_at), INDEX idx_conv_api_visibility(tenant_id,api_only), INDEX(tenant_id,status,last_message_at), INDEX idx_conv_archived(tenant_id,archived_at), INDEX idx_conv_deleted(tenant_id,deleted_at));
CREATE TABLE messages (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, meta_coexistence_changed_at BIGINT UNSIGNED NOT NULL DEFAULT 0, meta_coexistence_revoked TINYINT(1) NOT NULL DEFAULT 0, tenant_id BIGINT UNSIGNED NOT NULL, conversation_id BIGINT UNSIGNED NOT NULL, uuid CHAR(36) NOT NULL UNIQUE, external_message_id VARCHAR(190) NULL, direction ENUM('in','out') NOT NULL, sender_type ENUM('contact','user','bot','system') NOT NULL, sender_user_id BIGINT UNSIGNED NULL, type VARCHAR(40) NOT NULL DEFAULT 'text', body TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL, media_json JSON NULL, status VARCHAR(40) NULL, sent_at DATETIME NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_external(tenant_id,external_message_id), INDEX idx_inbox_rank(tenant_id,conversation_id,sent_at,type), INDEX(conversation_id,sent_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS password_reset_tokens (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, used_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(token_hash), INDEX(user_id,expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE media_library (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, uuid CHAR(36) NOT NULL UNIQUE, original_name VARCHAR(255) NOT NULL, stored_path VARCHAR(500) NOT NULL, mime_type VARCHAR(120) NOT NULL, size_bytes BIGINT UNSIGNED NOT NULL, purpose ENUM('branding','chat','template','attachment') NOT NULL DEFAULT 'attachment', uploaded_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(tenant_id,purpose));
CREATE TABLE conversation_notes (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, conversation_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, body TEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE conversation_surveys (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, conversation_id BIGINT UNSIGNED NOT NULL, visitor_id BIGINT UNSIGNED NULL, rating TINYINT UNSIGNED NULL, resolved TINYINT(1) NULL, nivo_helpful TINYINT(1) NULL, comment VARCHAR(1000) NULL, requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, responded_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_conversation_survey(tenant_id,conversation_id), INDEX idx_survey_tenant(tenant_id,responded_at,requested_at));
CREATE TABLE tags (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(80) NOT NULL, color VARCHAR(20), UNIQUE KEY uq_tag(tenant_id,name));
CREATE TABLE conversation_tags (conversation_id BIGINT UNSIGNED NOT NULL, tag_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY(conversation_id,tag_id));
CREATE TABLE quick_replies (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, shortcut VARCHAR(80) NOT NULL, title VARCHAR(120) NOT NULL, body TEXT NOT NULL, media_json JSON NULL, team_id BIGINT UNSIGNED NULL, active TINYINT(1) DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_qr(tenant_id,shortcut), INDEX idx_qr_tenant(tenant_id,active));
CREATE TABLE bot_profiles (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(100) NOT NULL DEFAULT 'NIVO', enabled TINYINT(1) NOT NULL DEFAULT 0, mode ENUM('rules','ai','hybrid') NOT NULL DEFAULT 'hybrid', provider VARCHAR(60) NULL, model VARCHAR(100) NULL, system_prompt TEXT NULL, fallback_message TEXT NULL, handoff_rules_json JSON NULL, business_hours_json JSON NULL, channel_policy_json JSON NULL, knowledge_enabled TINYINT(1) NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_bot_tenant(tenant_id));
CREATE TABLE bot_flows (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, uuid CHAR(36) NOT NULL UNIQUE, name VARCHAR(140) NOT NULL, version INT NOT NULL DEFAULT 1, status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft', definition_json JSON NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP);

CREATE TABLE IF NOT EXISTS agent_presence (
 tenant_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 status ENUM('online','busy','offline') NOT NULL DEFAULT 'online',
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,user_id),
 INDEX idx_agent_presence_status(tenant_id,status,updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE knowledge_sources (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, solution_id BIGINT UNSIGNED NULL, module_id BIGINT UNSIGNED NULL, name VARCHAR(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL, source_type ENUM('text','url','file','faq','integration') NOT NULL, source_ref VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL, content LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL, status ENUM('pending','ready','error') NOT NULL DEFAULT 'pending', approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending', updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX(tenant_id,status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE api_keys (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, uuid CHAR(36) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, key_prefix VARCHAR(20) NOT NULL, key_hash VARCHAR(255) NOT NULL, scopes_json JSON NOT NULL, expires_at DATETIME NULL, revoked_at DATETIME NULL, last_used_at DATETIME NULL, channel_id BIGINT UNSIGNED NULL, delivery_mode VARCHAR(20) NOT NULL DEFAULT 'inbox', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(tenant_id), INDEX idx_api_key_prefix(key_prefix), integration_id BIGINT UNSIGNED NULL, INDEX idx_api_keys_integration(tenant_id,integration_id,id));
CREATE TABLE outgoing_webhooks (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, uuid CHAR(36) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, url VARCHAR(500) NOT NULL, secret_ciphertext TEXT NOT NULL, events_json JSON NOT NULL, active TINYINT(1) DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE webhook_events (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NULL, provider VARCHAR(40) NOT NULL, event_key VARCHAR(190) NOT NULL, payload_json JSON NOT NULL, signature_valid TINYINT(1) NOT NULL DEFAULT 0, status ENUM('received','processing','processed','failed') NOT NULL DEFAULT 'received', attempts INT NOT NULL DEFAULT 0, received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, processed_at DATETIME NULL, UNIQUE KEY uq_event(provider,event_key), INDEX(status,received_at));
CREATE TABLE branding_settings (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL UNIQUE, app_title VARCHAR(120), logo_path VARCHAR(255), logo_dark_path VARCHAR(255), favicon_path VARCHAR(255), login_image_path VARCHAR(255), primary_color VARCHAR(20), secondary_color VARCHAR(20), surface_radius SMALLINT NOT NULL DEFAULT 14, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP);
CREATE TABLE audit_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NULL, user_id BIGINT UNSIGNED NULL, action VARCHAR(120) NOT NULL, entity_type VARCHAR(80), entity_id VARCHAR(190), ip_address VARCHAR(64), user_agent VARCHAR(500), metadata_json JSON NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(tenant_id,created_at));
CREATE TABLE user_sessions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, token_hash VARCHAR(255) NOT NULL UNIQUE, remember_me TINYINT(1) NOT NULL DEFAULT 0, ip_address VARCHAR(64), user_agent VARCHAR(500), expires_at DATETIME NOT NULL, revoked_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, last_active_epoch BIGINT UNSIGNED NULL);

INSERT IGNORE INTO plans(code,name,monthly_price,currency,max_users,max_channels,features_json) VALUES
('starter','Starter',0,'HNL',3,1,JSON_OBJECT('inbox',true,'bot','rules')),
('business','Business',0,'HNL',15,3,JSON_OBJECT('inbox',true,'bot','hybrid','api',true));

-- ZYNKO transactional email and notification center
CREATE TABLE correo_tipo (
  correo_tipo_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(60) NOT NULL UNIQUE,
  nombre VARCHAR(120) NOT NULL,
  descripcion VARCHAR(255) NULL,
  destinatario ENUM('internal','user','customer','owner','custom') NOT NULL DEFAULT 'internal',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  orden SMALLINT UNSIGNED NOT NULL DEFAULT 0
);

CREATE TABLE correo (
  correo_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  correo_tipo_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(120) NOT NULL DEFAULT 'Principal',
  metodo_envio ENUM('SMTP','GRAPH') NOT NULL DEFAULT 'SMTP',
  server VARCHAR(190) NULL,
  correo VARCHAR(190) NULL,
  destinatario VARCHAR(190) NULL,
  copia VARCHAR(1000) NULL,
  password TEXT NULL,
  port INT UNSIGNED NOT NULL DEFAULT 587,
  smtp_secure ENUM('tls','ssl') NOT NULL DEFAULT 'tls',
  tenant_graph_id VARCHAR(190) NULL,
  client_id VARCHAR(190) NULL,
  client_secret TEXT NULL,
  graph_user VARCHAR(190) NULL,
  save_to_sent_items TINYINT(1) NOT NULL DEFAULT 1,
  inbound_method ENUM('NONE','IMAP','GRAPH') NOT NULL DEFAULT 'NONE',
  imap_host VARCHAR(190) NULL,
  imap_port INT UNSIGNED NOT NULL DEFAULT 993,
  imap_secure ENUM('ssl','tls','none') NOT NULL DEFAULT 'ssl',
  imap_username VARCHAR(190) NULL,
  imap_password TEXT NULL,
  imap_folder VARCHAR(120) NOT NULL DEFAULT 'INBOX',
  inbound_enabled TINYINT(1) NOT NULL DEFAULT 0,
  inbound_last_test_at DATETIME NULL,
  inbound_last_test_status ENUM('ok','error') NULL,
  inbound_last_test_message VARCHAR(500) NULL,
  estado TINYINT(1) NOT NULL DEFAULT 1,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  last_test_at DATETIME NULL,
  last_test_status ENUM('ok','error') NULL,
  last_test_message VARCHAR(500) NULL,
  fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_correo_tenant_tipo (tenant_id,correo_tipo_id,estado)
);


CREATE TABLE system_event_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  level ENUM('info','warning','error') NOT NULL DEFAULT 'info',
  module VARCHAR(120) NOT NULL DEFAULT 'system',
  message VARCHAR(500) NOT NULL,
  context_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_system_logs_tenant (tenant_id,created_at),
  INDEX idx_system_logs_level (tenant_id,level,created_at)
);

CREATE TABLE notification_preferences (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  correo_tipo_id INT UNSIGNED NOT NULL,
  email_enabled TINYINT(1) NOT NULL DEFAULT 1,
  in_app_enabled TINYINT(1) NOT NULL DEFAULT 1,
  recipient_override VARCHAR(190) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_notification_pref (tenant_id,correo_tipo_id)
);

CREATE TABLE notification_runtime_settings (
  tenant_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  login_enabled TINYINT(1) NOT NULL DEFAULT 1,
  message_enabled TINYINT(1) NOT NULL DEFAULT 1,
  handoff_enabled TINYINT(1) NOT NULL DEFAULT 1,
  critical_enabled TINYINT(1) NOT NULL DEFAULT 1,
  cooldown_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mail_sender_routes (tenant_id BIGINT UNSIGNED NOT NULL, purpose VARCHAR(24) NOT NULL, mailbox VARCHAR(190) NOT NULL, verified_at DATETIME NULL, PRIMARY KEY(tenant_id,purpose)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notification_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NULL,
  correo_tipo_id INT UNSIGNED NULL,
  channel ENUM('email','in_app') NOT NULL,
  recipient VARCHAR(190) NULL,
  subject VARCHAR(255) NULL,
  status ENUM('queued','sent','failed','skipped') NOT NULL DEFAULT 'queued',
  provider ENUM('SMTP','GRAPH','SYSTEM') NOT NULL DEFAULT 'SYSTEM',
  error_message VARCHAR(1000) NULL,
  metadata_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  INDEX idx_notification_log (tenant_id,status,created_at)
);


CREATE TABLE IF NOT EXISTS service_monitor_state (
  service_key VARCHAR(120) NOT NULL PRIMARY KEY,
  service_name VARCHAR(190) NOT NULL,
  current_status ENUM('up','degraded','down','inactive') NOT NULL DEFAULT 'inactive',
  detail VARCHAR(1000) NULL,
  last_checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_notified_at DATETIME NULL,
  INDEX idx_service_monitor_status (current_status,last_checked_at)
);

CREATE TABLE IF NOT EXISTS service_monitor_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_key VARCHAR(120) NOT NULL,
  service_name VARCHAR(190) NOT NULL,
  old_status ENUM('up','degraded','down','inactive') NOT NULL,
  new_status ENUM('up','degraded','down','inactive') NOT NULL,
  detail VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_service_monitor_events (service_key,created_at)
);

CREATE TABLE user_navigation_preferences (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  sidebar_mode ENUM('expanded','collapsed','hidden') NOT NULL DEFAULT 'expanded',
  pinned_menu_json JSON NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_nav (tenant_id,user_id)
);

INSERT IGNORE INTO correo_tipo(codigo,nombre,descripcion,destinatario,orden) VALUES
('system_alerts','Alertas del sistema','Errores críticos, salud del sistema e integraciones.','owner',10),
('security','Seguridad y accesos','Inicios de sesión, cambios de contraseña y eventos de seguridad.','user',20),
('company_lifecycle','Empresas y suscripciones','Alta de empresas, cambios de plan, pagos, vencimientos y bloqueos.','owner',30),
('channel_events','Canales e integraciones','Conexión, desconexión y fallos de WhatsApp, Messenger y futuros canales.','owner',40),
('user_management','Usuarios y equipo','Invitaciones, altas, bajas y cambios de acceso.','user',50),
('conversation_alerts','Conversaciones','Asignaciones, escalaciones y eventos que requieren atención.','user',60),
('nivo_ai','NIVO e IA','Alertas del asistente, handoff, conocimiento y automatizaciones.','owner',70),
('billing','Facturación y cobros','Recibos, recordatorios, vencimientos y suspensión por pago.','owner',80),
('reports','Reportes programados','Resúmenes y reportes enviados por correo.','custom',90),
('email_tests','Pruebas de correo','Mensajes de prueba para validar SMTP o Microsoft Graph.','custom',100);

-- Realtime/WebSocket event bus. The WebSocket daemon consumes pending events and
-- broadcasts them only to clients belonging to the same tenant.
CREATE TABLE realtime_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  event_type VARCHAR(80) NOT NULL,
  entity_type VARCHAR(80) NULL,
  entity_id VARCHAR(190) NULL,
  payload_json JSON NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_realtime_tenant_id (tenant_id,id),
  INDEX idx_realtime_created (created_at)
);

-- Commercial plan enforcement and external API hardening
CREATE TABLE IF NOT EXISTS subscription_plans (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(50) NULL UNIQUE,
 name VARCHAR(120) NOT NULL,
 monthly_price DECIMAL(12,2) NOT NULL DEFAULT 0,
 currency VARCHAR(8) NOT NULL DEFAULT 'HNL',
 max_users INT NULL,
 max_channels INT NULL,
 distinct_external_types TINYINT(1) NOT NULL DEFAULT 0,
 max_webchat_sites INT NULL,
 max_daily_chats INT NULL,
 max_monthly_chats INT NULL,
 allowed_channels_json JSON NULL,
 module_access_json JSON NULL,
 features_json JSON NULL,
 external_ai_included TINYINT(1) NOT NULL DEFAULT 0,
 external_ai_monthly_tokens BIGINT UNSIGNED NULL,
 external_ai_channels_json JSON NULL,
 is_default_free TINYINT(1) NOT NULL DEFAULT 0,
 is_free_plan TINYINT(1) NOT NULL DEFAULT 0,
 is_featured TINYINT(1) NOT NULL DEFAULT 0,
 featured_label VARCHAR(60) NULL,
 is_available TINYINT(1) NOT NULL DEFAULT 0,
 availability_label VARCHAR(80) NULL,
 availability_message VARCHAR(255) NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS tenant_subscriptions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 plan_id BIGINT UNSIGNED NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'active',
 starts_at DATETIME NULL, ends_at DATETIME NULL, UNIQUE KEY uq_tenant_subscription(tenant_id)
);

CREATE TABLE IF NOT EXISTS plan_upgrade_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 plan_id BIGINT UNSIGNED NOT NULL,
 requested_by BIGINT UNSIGNED NOT NULL,
 status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
 note VARCHAR(500) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 resolved_at DATETIME NULL,
 resolved_by BIGINT UNSIGNED NULL,
 INDEX idx_plan_request_tenant_status(tenant_id,status,created_at),
 INDEX idx_plan_request_plan_status(plan_id,status)
);

CREATE TABLE IF NOT EXISTS registration_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 company_name VARCHAR(160) NOT NULL,
 business_id VARCHAR(80) NULL,
 owner_name VARCHAR(160) NOT NULL,
 phone VARCHAR(50) NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 verification_code_hash VARCHAR(255) NOT NULL,
 code_expires_at DATETIME NOT NULL,
 attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 send_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
 window_started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 last_sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 status ENUM('pending','verified','blocked') NOT NULL DEFAULT 'pending',
 ip_address VARCHAR(64) NULL,
 user_agent VARCHAR(500) NULL,
 terms_version INT UNSIGNED NULL,
 terms_accepted_at DATETIME NULL,
 verified_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX(status,code_expires_at), INDEX(ip_address,last_sent_at)
);

-- Catálogo comercial sincronizado con upgrade-omnichannel.sql (v024).
-- max_channels reserva un cupo para NIVO Web Chat: externos 0 / 1 / 2 / 10.
INSERT IGNORE INTO subscription_plans(code,name,monthly_price,currency,max_users,max_channels,max_webchat_sites,max_daily_chats,max_monthly_chats,allowed_channels_json,module_access_json,features_json,external_ai_included,external_ai_monthly_tokens,external_ai_channels_json,is_default_free,is_featured,featured_label,is_available,availability_label,availability_message,active) VALUES
('free','Gratis',0,'USD',NULL,1,1,5,NULL,JSON_ARRAY('webchat'),JSON_OBJECT('dashboard',1,'inbox',1,'channels',1,'webchat',1,'billing',1,'onboarding',1,'users',1,'chatbot',0,'automations',0,'integrations',0,'email',0,'settings',0,'api',0),JSON_ARRAY('NIVO Web Chat incluido','1 sitio autorizado para NIVO Web Chat','5 chats nuevos por día','Mensajes ilimitados dentro de cada chat','Usuarios de ZYNKO ilimitados'),0,NULL,JSON_ARRAY(),1,0,NULL,1,'Disponible',NULL,1),
('starter','Starter',19,'USD',NULL,2,2,NULL,500,JSON_ARRAY('webchat','whatsapp'),JSON_OBJECT('dashboard',1,'inbox',1,'channels',1,'webchat',1,'billing',1,'onboarding',1,'users',1,'chatbot',0,'automations',0,'integrations',1,'email',1,'settings',1,'api',1),JSON_ARRAY('NIVO Web Chat incluido','2 sitios autorizados para NIVO Web Chat','500 chats nuevos por mes','API para conectar sitios y sistemas externos','Bandeja omnicanal y contactos','Usuarios de ZYNKO ilimitados'),0,NULL,JSON_ARRAY(),0,0,NULL,0,'Próximamente','Estamos trabajando para habilitar todos los canales y capacidades de este plan. Estará disponible muy pronto.',1),
('pro','Pro',49,'USD',NULL,3,5,NULL,3000,JSON_ARRAY('webchat','whatsapp','messenger','instagram'),JSON_OBJECT('dashboard',1,'inbox',1,'channels',1,'webchat',1,'billing',1,'onboarding',1,'users',1,'chatbot',1,'automations',1,'integrations',1,'email',1,'settings',1,'api',1),JSON_ARRAY('NIVO Web Chat incluido','5 sitios autorizados para NIVO Web Chat','3,000 chats nuevos por mes','API completa para integraciones externas','NIVO IA y automatizaciones','Asignación de conversaciones, reportes y auditoría','Usuarios de ZYNKO ilimitados'),1,250000,JSON_ARRAY('webchat','whatsapp','messenger','instagram','api'),0,1,'Más popular',0,'Próximamente','Estamos trabajando para habilitar todos los canales y capacidades de este plan. Estará disponible muy pronto.',1),
('business','Business',99,'USD',NULL,5,10,NULL,10000,JSON_ARRAY('webchat','whatsapp','messenger','instagram','telegram','email','threads','x'),JSON_OBJECT('dashboard',1,'inbox',1,'channels',1,'webchat',1,'billing',1,'onboarding',1,'users',1,'chatbot',1,'automations',1,'integrations',1,'email',1,'settings',1,'api',1),JSON_ARRAY('NIVO Web Chat incluido','10 sitios autorizados para NIVO Web Chat','10,000 chats nuevos por mes','API completa con mayor capacidad','NIVO IA y automatizaciones avanzadas','Reportes avanzados y auditoría completa','Soporte prioritario','Usuarios de ZYNKO ilimitados'),1,1000000,JSON_ARRAY('webchat','whatsapp','messenger','instagram','telegram','email','api'),0,0,NULL,0,'Próximamente','Estamos trabajando para habilitar todos los canales y capacidades de este plan. Estará disponible muy pronto.',1);

CREATE TABLE IF NOT EXISTS ai_provider_settings(
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY DEFAULT 1,
 provider VARCHAR(30) NOT NULL DEFAULT 'openai', enabled TINYINT(1) NOT NULL DEFAULT 0,
 api_key_ciphertext TEXT NULL, admin_key_ciphertext TEXT NULL,
 model VARCHAR(120) NOT NULL DEFAULT 'gpt-6-luna', fallback_only TINYINT(1) NOT NULL DEFAULT 1,
 monthly_budget_usd DECIMAL(12,4) NULL,
 input_cost_per_million DECIMAL(12,6) NOT NULL DEFAULT 0.050000,
 cached_input_cost_per_million DECIMAL(12,6) NOT NULL DEFAULT 0.005000,
 output_cost_per_million DECIMAL(12,6) NOT NULL DEFAULT 0.250000,
 max_output_tokens INT UNSIGNED NOT NULL DEFAULT 700,
 remote_month_cost_usd DECIMAL(12,4) NULL, remote_cost_refreshed_at DATETIME NULL,
 last_test_at DATETIME NULL, last_test_status VARCHAR(20) NULL, last_test_message VARCHAR(500) NULL,
 updated_by BIGINT UNSIGNED NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT IGNORE INTO ai_provider_settings(id,provider,enabled,model,fallback_only) VALUES(1,'openai',0,'gpt-6-luna',1);
CREATE TABLE IF NOT EXISTS tenant_ai_settings(
 tenant_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, enabled TINYINT(1) NOT NULL DEFAULT 0,
 allowed_channels_json JSON NULL, allowed_origins_json JSON NULL,
 max_requests_per_minute INT UNSIGNED NOT NULL DEFAULT 60, redact_sensitive TINYINT(1) NOT NULL DEFAULT 1,
 require_approved_knowledge TINYINT(1) NOT NULL DEFAULT 1, log_decisions TINYINT(1) NOT NULL DEFAULT 1,
 updated_by BIGINT UNSIGNED NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS ai_usage_logs(
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 conversation_id BIGINT UNSIGNED NULL, provider VARCHAR(30) NOT NULL DEFAULT 'openai',
 channel_type VARCHAR(50) NOT NULL, model VARCHAR(120) NOT NULL, request_id VARCHAR(190) NULL,
 input_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0, cached_input_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0,
 output_tokens BIGINT UNSIGNED NOT NULL DEFAULT 0, estimated_cost_usd DECIMAL(14,8) NOT NULL DEFAULT 0,
 status ENUM('ok','error','blocked') NOT NULL DEFAULT 'ok', error_message VARCHAR(1000) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_ai_usage_tenant_month(tenant_id,created_at), INDEX idx_ai_usage_provider_month(provider,created_at), INDEX idx_ai_usage_conversation(conversation_id)
);

CREATE TABLE IF NOT EXISTS api_message_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 api_key_id BIGINT UNSIGNED NOT NULL, channel_id BIGINT UNSIGNED NOT NULL,
 message_id BIGINT UNSIGNED NOT NULL, destination VARCHAR(80) NOT NULL,
 delivery_mode VARCHAR(20) NOT NULL DEFAULT 'independent',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_api_history_message(message_id), INDEX idx_api_history_tenant(tenant_id,created_at), INDEX idx_api_history_key(tenant_id,api_key_id)
);
CREATE TABLE IF NOT EXISTS api_request_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 api_key_id BIGINT UNSIGNED NOT NULL, endpoint VARCHAR(190) NOT NULL,
 idempotency_key VARCHAR(190) NULL, http_status SMALLINT NOT NULL, payload_hash CHAR(64) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(tenant_id,created_at)
);
CREATE TABLE IF NOT EXISTS api_client_policies (
 api_key_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 allowed_origins_json JSON NULL, allowed_ips_json JSON NULL, rate_limit_per_minute INT UNSIGNED NOT NULL DEFAULT 120,
 require_https TINYINT(1) NOT NULL DEFAULT 1, active TINYINT(1) NOT NULL DEFAULT 1,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_api_policy_tenant(tenant_id,active)
);
CREATE TABLE IF NOT EXISTS api_rate_limits (
 api_key_id BIGINT UNSIGNED NOT NULL, bucket_minute CHAR(12) NOT NULL,
 request_count INT UNSIGNED NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(api_key_id,bucket_minute)
);
CREATE TABLE IF NOT EXISTS api_idempotency (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 idempotency_key VARCHAR(190) NOT NULL, response_json JSON NOT NULL, http_status SMALLINT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_api_idem(tenant_id,idempotency_key)
);



-- Aprendizaje supervisado de NIVO por tenant
CREATE TABLE IF NOT EXISTS nivo_learning_queue (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  conversation_id BIGINT UNSIGNED NULL,
  channel_type VARCHAR(40) NULL,
  question VARCHAR(1200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  normalized_question VARCHAR(1200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  suggested_answer TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
  source_hint VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
  occurrences INT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('pending','review','approved','rejected') NOT NULL DEFAULT 'pending',
  first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  INDEX idx_nivo_learning_tenant_status(tenant_id,status,last_seen_at),
  INDEX idx_nivo_learning_conversation(tenant_id,conversation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE nivo_rules (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,name VARCHAR(160) NOT NULL,keywords VARCHAR(500) NOT NULL,response TEXT NOT NULL,priority INT NOT NULL DEFAULT 100,active TINYINT(1) NOT NULL DEFAULT 1,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX idx_nivo_rules_tenant(tenant_id,active,priority)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- CRM ligero de contactos y seguimiento
CREATE TABLE IF NOT EXISTS contact_categories (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(80) NOT NULL, color VARCHAR(20) NULL, active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, inbox_stage TINYINT(1) NOT NULL DEFAULT 0, UNIQUE KEY uq_contact_category(tenant_id,name));
CREATE TABLE IF NOT EXISTS contact_category_map (contact_id BIGINT UNSIGNED NOT NULL, category_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY(contact_id,category_id));
CREATE TABLE IF NOT EXISTS conversation_category_map (conversation_id BIGINT UNSIGNED NOT NULL, category_id BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(conversation_id,category_id), INDEX idx_conversation_category(category_id,conversation_id));
CREATE TABLE IF NOT EXISTS conversation_followups (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, conversation_id BIGINT UNSIGNED NULL, contact_id BIGINT UNSIGNED NULL, scheduled_zone VARCHAR(64) NULL, request_key CHAR(32) CHARACTER SET ascii NULL, replaces_id BIGINT UNSIGNED NULL, follow_up_at DATETIME NOT NULL, status ENUM('pending','done','cancelled') NOT NULL DEFAULT 'pending', note VARCHAR(500) NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, commercial_context JSON NULL, UNIQUE KEY uq_followup_request(tenant_id,request_key), INDEX idx_followup_contact(tenant_id,contact_id,status,follow_up_at), INDEX(tenant_id,status,follow_up_at));
CREATE TABLE IF NOT EXISTS contact_activity (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, contact_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NULL, action VARCHAR(80) NOT NULL, detail VARCHAR(500) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(tenant_id,contact_id,created_at));

CREATE TABLE IF NOT EXISTS commercial_interests (
 tenant_id BIGINT UNSIGNED NOT NULL, contact_id BIGINT UNSIGNED NOT NULL, solution_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,contact_id,solution_id), INDEX idx_interest_solution(tenant_id,solution_id,contact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS commercial_opportunities (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, contact_id BIGINT UNSIGNED NOT NULL,
 solution_id BIGINT UNSIGNED NOT NULL, responsible_id BIGINT UNSIGNED NOT NULL, title VARCHAR(160) NOT NULL,
 state ENUM('open','proposal','won','lost','archived') NOT NULL DEFAULT 'open', tentative_date DATE NULL,
 note VARCHAR(500) NULL, revision INT UNSIGNED NOT NULL DEFAULT 1, request_key CHAR(32) CHARACTER SET ascii NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_opportunity_request(tenant_id,request_key), INDEX idx_opportunity_contact(tenant_id,contact_id,state,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Preferencias personales de interfaz sincronizadas por usuario (tema, ayuda y estado visual entre dispositivos). Runtime también la crea/actualiza para instalaciones existentes.
CREATE TABLE IF NOT EXISTS user_preferences (
  user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  theme ENUM('system','light','dark') NOT NULL DEFAULT 'system',
  context_help TINYINT(1) NOT NULL DEFAULT 1,
  ui_preferences_json JSON NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);


-- Preferencias premium de la bandeja omnicanal
CREATE TABLE IF NOT EXISTS inbox_preferences (
  user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  channel_type VARCHAR(40) NOT NULL DEFAULT 'all',
  assignment_filter VARCHAR(30) NOT NULL DEFAULT 'all',
  priority_filter VARCHAR(30) NOT NULL DEFAULT 'all',
  category_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  state_filter VARCHAR(30) NOT NULL DEFAULT 'active',
  attention_filter VARCHAR(30) NOT NULL DEFAULT 'all',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS conversation_audit_logs(
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  conversation_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(40) NOT NULL,
  details_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_conv_audit(tenant_id,conversation_id,created_at)
);


-- NIVO Web Chat
CREATE TABLE IF NOT EXISTS webchat_widgets(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,channel_id BIGINT UNSIGNED NULL,name VARCHAR(120) NOT NULL DEFAULT 'NIVO Web Chat',public_key CHAR(40) NOT NULL UNIQUE,enabled TINYINT(1) NOT NULL DEFAULT 1,position VARCHAR(30) NOT NULL DEFAULT 'bottom-right',display_mode ENUM('launcher','open') NOT NULL DEFAULT 'launcher',offset_x INT NOT NULL DEFAULT 24,offset_y INT NOT NULL DEFAULT 24,accent_color VARCHAR(20) NOT NULL DEFAULT '#0F766E',launcher_icon VARCHAR(30) NOT NULL DEFAULT 'nivo',launcher_label VARCHAR(255) NULL,sound_enabled TINYINT(1) NOT NULL DEFAULT 1,privacy_enabled TINYINT(1) NOT NULL DEFAULT 0,privacy_text VARCHAR(240) NULL,privacy_url VARCHAR(500) NULL,welcome_title VARCHAR(160) NOT NULL DEFAULT '¡Hola! Soy NIVO',assistant_subtitle VARCHAR(190) NULL,welcome_message VARCHAR(500) NOT NULL DEFAULT '¿En qué puedo ayudarte hoy?',ask_name TINYINT(1) NOT NULL DEFAULT 1,ask_email TINYINT(1) NOT NULL DEFAULT 0,profile_required TINYINT(1) NOT NULL DEFAULT 0,allow_multiple_domains TINYINT(1) NOT NULL DEFAULT 1,experience_json JSON NULL,created_by BIGINT UNSIGNED NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX(tenant_id,enabled));
CREATE TABLE IF NOT EXISTS webchat_installations(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,widget_id BIGINT UNSIGNED NOT NULL,installation_key CHAR(40) NOT NULL,domain VARCHAR(255) NOT NULL,application_code VARCHAR(32) NOT NULL DEFAULT 'web',label VARCHAR(120) NULL,survey_questions JSON NULL,profile_json JSON NULL,enabled TINYINT(1) NOT NULL DEFAULT 1,created_by BIGINT UNSIGNED NULL,first_seen_at DATETIME NULL,last_seen_at DATETIME NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_installation_key(installation_key),UNIQUE KEY uq_widget_domain(widget_id,domain,application_code),INDEX(tenant_id,enabled));
CREATE TABLE IF NOT EXISTS webchat_visitors(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED NOT NULL,widget_id BIGINT UNSIGNED NOT NULL,installation_id BIGINT UNSIGNED NULL,visitor_token CHAR(64) NOT NULL UNIQUE,token_expires_at DATETIME NULL,
 token_rotated_at DATETIME NULL,
 token_generation BIGINT UNSIGNED NOT NULL DEFAULT 0,
 previous_token_digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 previous_token_until DATETIME NULL, INDEX idx_webchat_previous_digest(previous_token_digest),contact_id BIGINT UNSIGNED NULL,conversation_id BIGINT UNSIGNED NULL,name VARCHAR(160) NULL,email VARCHAR(190) NULL,origin_domain VARCHAR(255) NULL,last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(tenant_id,widget_id),INDEX(conversation_id));

-- ZYNKO V2.17 · NIVO Knowledge Hub
CREATE TABLE IF NOT EXISTS nivo_solutions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(120) NOT NULL, code VARCHAR(80) NOT NULL, description VARCHAR(700) NULL,
 active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_nivo_solution(tenant_id,code), INDEX(tenant_id,active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS nivo_solution_modules (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 solution_id BIGINT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, description VARCHAR(500) NULL,
 active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_nivo_module(solution_id,name), INDEX(tenant_id,solution_id,active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS nivo_contact_solutions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 contact_id BIGINT UNSIGNED NOT NULL, solution_id BIGINT UNSIGNED NOT NULL,
 external_customer_code VARCHAR(120) NULL, external_base_url VARCHAR(500) NULL,
 active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_nivo_contact_solution(contact_id,solution_id), INDEX(tenant_id,contact_id,active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS dashboard_preferences (
 user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 widgets_json TEXT NULL,
 quick_actions_json TEXT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS automation_flows (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, uuid CHAR(36) NOT NULL UNIQUE, name VARCHAR(160) NOT NULL, trigger_type VARCHAR(60) NOT NULL DEFAULT 'message_received', channel_type VARCHAR(50) NOT NULL DEFAULT 'all', status ENUM('draft','active','paused','archived') NOT NULL DEFAULT 'draft', definition_json JSON NOT NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_automation_tenant(tenant_id,status,trigger_type)
);
CREATE TABLE IF NOT EXISTS social_automation_rules (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, channel_type VARCHAR(30) NOT NULL, rule_type VARCHAR(40) NOT NULL, name VARCHAR(160) NOT NULL, keywords VARCHAR(1000) NULL, response_text TEXT NULL, active TINYINT(1) NOT NULL DEFAULT 1, settings_json JSON NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_social_auto_tenant(tenant_id,channel_type,rule_type,active)
);
CREATE TABLE IF NOT EXISTS outbound_campaigns (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, uuid CHAR(36) NOT NULL UNIQUE, name VARCHAR(160) NOT NULL, channel_type VARCHAR(30) NOT NULL DEFAULT 'whatsapp', audience_type VARCHAR(40) NOT NULL DEFAULT 'all_contacts', template_name VARCHAR(160) NULL, message_body TEXT NOT NULL, status ENUM('draft','scheduled','running','paused','completed','cancelled') NOT NULL DEFAULT 'draft', scheduled_at DATETIME NULL, total_recipients INT NOT NULL DEFAULT 0, queued_count INT NOT NULL DEFAULT 0, sent_count INT NOT NULL DEFAULT 0, delivered_count INT NOT NULL DEFAULT 0, failed_count INT NOT NULL DEFAULT 0, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_campaign_tenant(tenant_id,status,scheduled_at)
);
CREATE TABLE IF NOT EXISTS campaign_recipients (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, campaign_id BIGINT UNSIGNED NOT NULL, contact_id BIGINT UNSIGNED NOT NULL, destination VARCHAR(190) NULL, status ENUM('pending','queued','sent','delivered','failed','skipped','uncertain') NOT NULL DEFAULT 'pending', provider_message_id VARCHAR(190) NULL, error_message VARCHAR(500) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_campaign_contact(campaign_id,contact_id), INDEX idx_campaign_recipient(tenant_id,campaign_id,status)
);
CREATE TABLE IF NOT EXISTS whatsapp_ai_call_profiles (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, name VARCHAR(160) NOT NULL, channel_id BIGINT UNSIGNED NULL, enabled TINYINT(1) NOT NULL DEFAULT 0, provider VARCHAR(80) NOT NULL DEFAULT 'meta', voice_name VARCHAR(120) NULL, system_prompt TEXT NULL, handoff_enabled TINYINT(1) NOT NULL DEFAULT 1, settings_json JSON NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX idx_ai_calls_tenant(tenant_id,enabled)
);


CREATE TABLE IF NOT EXISTS whatsapp_ai_calls (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, profile_id BIGINT UNSIGNED NOT NULL, channel_id BIGINT UNSIGNED NOT NULL, external_call_id VARCHAR(190) NULL, caller VARCHAR(190) NULL, status ENUM('ringing','answered','completed','failed','rejected') NOT NULL DEFAULT 'ringing', event_json JSON NULL, started_at DATETIME NULL, answered_at DATETIME NULL, ended_at DATETIME NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_ai_call_external(tenant_id,external_call_id), INDEX idx_ai_call_status(tenant_id,status,updated_at)
);

CREATE TABLE system_settings (setting_key VARCHAR(80) PRIMARY KEY, setting_value TEXT NOT NULL, updated_by BIGINT UNSIGNED NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP);
INSERT IGNORE INTO system_settings(setting_key,setting_value) VALUES('app_version','2.31.199');
-- Los planes incluidos ya reflejan la configuración comercial vigente; evitar migraciones históricas que los reescriban.
INSERT IGNORE INTO system_settings(setting_key,setting_value) VALUES ('commercial_catalog_2_31_144','1'),('commercial_whatsapp_2_31_145','1'),('commercial_catalog_2_31_146','1'),('commercial_catalog_2_31_152','1'),('commercial_plan_config_2_31_154','1');
UPDATE subscription_plans SET distinct_external_types=1 WHERE code IN ('free','starter','pro','business');
INSERT IGNORE INTO system_settings(setting_key,setting_value) VALUES
('seo_site_name','ZYNKO'),
('seo_description','Plataforma SaaS omnicanal para centralizar conversaciones, Web Chat, automatización y atención humana.'),
('seo_site_url',''),
('seo_locale','es_HN'),
('seo_twitter',''),
('seo_google_verification',''),
('seo_bing_verification',''),
('monitor_enabled','1'),
('monitor_email',''),
('monitor_auto_recover_ws','1'),
('monitor_notify_recovery','1'),
('public_parent_name','ES MULTISERVICIOS'),
('public_parent_url','https://esmultiservicios.com/'),
('public_social_facebook_url','https://www.facebook.com/esmultiserv'),
('public_social_facebook_enabled','1'),
('public_social_facebook_order','1'),
('public_social_instagram_url',''),
('public_social_instagram_enabled','0'),
('public_social_instagram_order','2'),
('public_social_tiktok_url','https://www.tiktok.com/@evelasquez91'),
('public_social_tiktok_enabled','1'),
('public_social_tiktok_order','3'),
('public_social_youtube_url',''),
('public_social_youtube_enabled','0'),
('public_social_youtube_order','4'),
('public_social_linkedin_url',''),
('public_social_linkedin_enabled','0'),
('public_social_linkedin_order','5'),
('public_social_float_enabled','1'),
('public_social_float_side','right'),
('public_social_float_vertical','center'),
('public_social_footer_enabled','1'),
('public_turnstile_enabled','0'),
('public_turnstile_site_key',''),
('public_turnstile_secret',''),
('public_turnstile_hostname','');


-- V2.27.3 · Términos y Condiciones administrables
CREATE TABLE IF NOT EXISTS legal_documents(
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  document_key VARCHAR(80) NOT NULL UNIQUE,
  title VARCHAR(190) NOT NULL,
  content LONGTEXT NOT NULL,
  title_en VARCHAR(190) NULL,
  content_en LONGTEXT NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  updated_by BIGINT UNSIGNED NULL,
  published_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO legal_documents(document_key,title,content,version,updated_by,published_at) VALUES
('terms_conditions','Términos y Condiciones','1. Objeto y alcance
Estos Términos y Condiciones regulan el acceso, registro y uso de ZYNKO, una plataforma SaaS omnicanal para la gestión de conversaciones, canales, contactos, usuarios y herramientas asociadas. Al registrar una empresa o utilizar el servicio, la persona usuaria acepta cumplir estas condiciones y las políticas vigentes que resulten aplicables.

2. Registro, cuenta y verificación
La persona que registra una empresa declara que la información proporcionada es verdadera, actual y suficiente, y que cuenta con autorización para actuar en nombre de la empresa cuando corresponda. El correo electrónico debe verificarse mediante el código enviado por ZYNKO antes de completar la activación. Cada cuenta es personal y las credenciales no deben compartirse con personas no autorizadas.

3. Administración de la empresa y usuarios autorizados
La empresa es responsable de administrar sus usuarios, roles, permisos y accesos internos. Las acciones realizadas por usuarios autorizados se considerarán efectuadas dentro del ámbito de la cuenta empresarial, salvo evidencia de acceso no autorizado reportado oportunamente. La empresa debe retirar accesos cuando una persona deje de estar autorizada.

4. Uso aceptable del servicio
ZYNKO debe utilizarse de forma lícita, responsable y conforme a las reglas de los canales conectados. No se permite fraude, suplantación, spam, campañas no autorizadas, abuso, acoso, distribución de contenido ilícito, intento de acceso a cuentas ajenas, extracción masiva no autorizada, malware, ingeniería inversa abusiva ni actividades destinadas a degradar, interrumpir o evadir la seguridad o los límites del servicio.

5. Mensajería, consentimiento y canales de terceros
La empresa es responsable de contar con las autorizaciones, bases legales y consentimientos necesarios para contactar a sus clientes y procesar sus datos. WhatsApp, Meta, correo electrónico, sitios web y otros canales o integraciones pueden estar sujetos a términos, políticas, revisiones, límites y disponibilidad de terceros. ZYNKO no controla cambios, suspensiones o restricciones impuestas directamente por dichos proveedores.

6. Plan Gratis y límites de uso
El Plan Gratis incluye únicamente las capacidades, canales y límites mostrados en el registro o dentro de ZYNKO. Los límites pueden incluir cantidad de sitios, usuarios, conversaciones nuevas, almacenamiento, integraciones u otras capacidades. Cuando se alcance un límite, determinadas funciones pueden quedar restringidas hasta el siguiente período aplicable o hasta realizar un cambio de plan. Las condiciones visibles en el sistema prevalecen para determinar las capacidades vigentes del plan.

7. Planes de pago, facturación y renovaciones
Cuando la empresa contrate un plan de pago, se aplicarán el precio, moneda, ciclo, fecha de renovación, impuestos y condiciones de cobro mostrados al momento de la contratación o acordados comercialmente. La continuidad de funciones de pago puede depender de que la suscripción se encuentre activa y al día. Cualquier condición comercial especial acordada por escrito se aplicará únicamente a la cuenta correspondiente.

8. Datos, propiedad y responsabilidad de la empresa
La empresa conserva la responsabilidad sobre la información que incorpora, envía, recibe o administra mediante ZYNKO. Debe garantizar que cuenta con los derechos y autorizaciones necesarios sobre contactos, mensajes, archivos y demás contenido tratado en la plataforma. La empresa es responsable de la exactitud de sus datos y de las decisiones tomadas a partir de ellos.

9. Privacidad y seguridad
ZYNKO aplica medidas técnicas y organizativas razonables para proteger la confidencialidad, integridad y disponibilidad de la información, incluyendo separación lógica entre empresas y controles de acceso. Ningún sistema puede garantizar seguridad absoluta. La empresa debe proteger sus credenciales, utilizar contraseñas seguras y comunicar de inmediato cualquier sospecha de acceso no autorizado o incidente relacionado con su cuenta.

10. Integraciones, API y servicios externos
Las funciones conectadas con servicios externos, APIs, webhooks o proveedores de mensajería dependen de la disponibilidad y condiciones de dichos servicios. La empresa es responsable de custodiar claves, tokens y credenciales de integración que administre. ZYNKO puede limitar o revocar una integración que genere riesgo de seguridad, abuso o incumplimiento.

11. Disponibilidad, mantenimiento y evolución del servicio
ZYNKO puede realizar mantenimiento, correcciones, actualizaciones, mejoras técnicas, cambios de interfaz o ajustes necesarios para seguridad, rendimiento y continuidad. Cuando sea razonablemente posible, los mantenimientos que puedan afectar significativamente la disponibilidad serán gestionados buscando reducir el impacto operativo. Las funciones pueden evolucionar, ser sustituidas o reorganizadas entre versiones.

12. Suspensión, restricciones y cierre de cuenta
ZYNKO puede limitar, suspender o cerrar el acceso cuando exista incumplimiento grave de estos términos, uso abusivo, fraude, riesgo de seguridad, falta de pago en servicios contratados, requerimiento legal o afectación a terceros o a la infraestructura. Cuando corresponda y sea razonablemente posible, se comunicará la situación a la empresa para que pueda corregirla.

13. Conservación, exportación y eliminación de información
La disponibilidad de exportaciones, respaldos, retención y eliminación de información dependerá de las funciones del plan, la configuración de la cuenta y las obligaciones legales aplicables. Antes de cerrar definitivamente una cuenta, la empresa debe obtener las copias o exportaciones que necesite cuando la función esté disponible.

14. Propiedad intelectual
ZYNKO, su interfaz, software, componentes, documentación, marcas y elementos propios están protegidos por los derechos correspondientes. Estos términos no transfieren propiedad intelectual sobre la plataforma. La empresa conserva los derechos que le correspondan sobre su propio contenido y datos.

15. Limitación razonable de responsabilidad
ZYNKO busca ofrecer un servicio estable y seguro, pero pueden existir interrupciones, errores, eventos externos o fallas de proveedores de terceros. En la medida permitida por la normativa aplicable, ZYNKO no será responsable por pérdidas indirectas derivadas de usos indebidos, credenciales comprometidas por la empresa, fallas de servicios externos o decisiones tomadas exclusivamente con base en información ingresada por usuarios. Esta cláusula no excluye responsabilidades que legalmente no puedan limitarse.

16. Cambios en estos Términos y Condiciones
Estos términos pueden actualizarse para reflejar cambios legales, operativos, comerciales, de seguridad o funcionalidad. Cada publicación genera una nueva versión con su fecha correspondiente. Durante el registro se conserva la versión aceptada y la fecha de aceptación. Cuando un cambio requiera una nueva aceptación de usuarios existentes, ZYNKO podrá solicitarla dentro de la plataforma.

17. Ley aplicable y disposiciones obligatorias
La relación se interpretará conforme a la legislación aplicable a la entidad que presta el servicio y a las normas imperativas que correspondan al cliente. Si alguna disposición resulta inválida o inaplicable, las demás continuarán vigentes en la medida permitida por la ley.

18. Contacto y soporte
Las consultas relacionadas con estos Términos y Condiciones, seguridad, privacidad o administración de la cuenta deben realizarse mediante los canales oficiales de soporte informados dentro de ZYNKO o por el proveedor del servicio.',1,NULL,NOW());

-- V2.29.4 · Formulario público de contacto
CREATE TABLE IF NOT EXISTS public_contact_inquiries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  company VARCHAR(160) NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(50) NULL,
  subject_code VARCHAR(60) NOT NULL,
  subject_label VARCHAR(160) NOT NULL,
  source_code VARCHAR(60) NOT NULL,
  source_label VARCHAR(190) NOT NULL,
  message TEXT NOT NULL,
  ip_address VARCHAR(64) NULL,
  user_agent VARCHAR(500) NULL,
  admin_mail_status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  confirmation_mail_status ENUM('pending','sent','failed','not_sent') NOT NULL DEFAULT 'not_sent',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_public_contact_created(created_at),
  INDEX idx_public_contact_email(email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- V2.31.88 · Auditoría anti-spam del formulario público
CREATE TABLE IF NOT EXISTS public_contact_security_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_hash CHAR(64) NULL,
  email_domain VARCHAR(190) NULL,
  risk_score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  verdict ENUM('clean','suspicious','blocked') NOT NULL DEFAULT 'clean',
  reasons_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_public_contact_security_ip(ip_hash,created_at),
  INDEX idx_public_contact_security_verdict(verdict,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- V2.29.7 · Analítica de visitas del sitio público
CREATE TABLE IF NOT EXISTS public_site_visits (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor_id CHAR(40) NOT NULL,
  ip_hash CHAR(64) NULL,
  referrer_host VARCHAR(190) NULL,
  device_type VARCHAR(20) NOT NULL DEFAULT 'desktop',
  browser VARCHAR(40) NULL,
  user_agent VARCHAR(500) NULL,
  visited_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_public_visit_date(visited_at),
  INDEX idx_public_visit_visitor(visitor_id,visited_at),
  INDEX idx_public_visit_device(device_type,visited_at),
  INDEX idx_public_visit_referrer(referrer_host,visited_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO system_settings(setting_key,setting_value) VALUES
('public_whatsapp_enabled','1'),
('public_whatsapp_number','+504 8913-6844'),
('public_whatsapp_message','Hola, quiero información sobre ZYNKO.');

-- ZYNKO V2.31.47 · Fuentes web configurables para NIVO
CREATE TABLE IF NOT EXISTS nivo_knowledge_websites (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(180) NOT NULL,
  base_url VARCHAR(500) NOT NULL,
  crawl_scope ENUM('page','domain') NOT NULL DEFAULT 'domain',
  exclude_paths TEXT NULL,
  max_pages SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  refresh_hours SMALLINT UNSIGNED NOT NULL DEFAULT 24,
  auto_sync TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  sync_status ENUM('never','syncing','ready','error') NOT NULL DEFAULT 'never',
  pages_count INT UNSIGNED NOT NULL DEFAULT 0,
  last_error VARCHAR(1000) NULL,
  last_synced_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_nivo_web_source(tenant_id,base_url),
  INDEX idx_nivo_web_due(tenant_id,active,auto_sync,last_synced_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- V2.31.87 · Seguridad anti-spam y trazabilidad de NIVO Web Chat
CREATE TABLE IF NOT EXISTS webchat_security_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  widget_id BIGINT UNSIGNED NOT NULL,
  installation_id BIGINT UNSIGNED NULL,
  visitor_id BIGINT UNSIGNED NULL,
  conversation_id BIGINT UNSIGNED NULL,
  origin_domain VARCHAR(255) NULL,
  ip_hash CHAR(64) NULL,
  user_agent VARCHAR(500) NULL,
  body_hash CHAR(64) NULL,
  score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  verdict ENUM('clean','suspicious','blocked') NOT NULL DEFAULT 'clean',
  reasons_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_wc_security_tenant_created(tenant_id,created_at),
  INDEX idx_wc_security_ip_created(tenant_id,ip_hash,created_at),
  INDEX idx_wc_security_body_created(tenant_id,body_hash,created_at),
  INDEX idx_wc_security_verdict(tenant_id,verdict,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webchat_conversation_security (
  tenant_id BIGINT UNSIGNED NOT NULL,
  conversation_id BIGINT UNSIGNED NOT NULL,
  origin_domain VARCHAR(255) NULL,
  ip_hash CHAR(64) NULL,
  user_agent VARCHAR(500) NULL,
  risk_score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  verdict ENUM('clean','suspicious','blocked') NOT NULL DEFAULT 'clean',
  blocked_events INT UNSIGNED NOT NULL DEFAULT 0,
  last_reason VARCHAR(500) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(tenant_id,conversation_id),
  INDEX idx_wc_conversation_security_verdict(tenant_id,verdict,risk_score)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ZYNKO V2.31.130 · Inteligencia conversacional multiempresa
CREATE TABLE IF NOT EXISTS nivo_conversation_memory(
  tenant_id BIGINT UNSIGNED NOT NULL,
  conversation_id BIGINT UNSIGNED NOT NULL,
  summary TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
  current_intent VARCHAR(120) NULL,
  language VARCHAR(12) NULL,
  entities_json JSON NULL,
  requirements_json JSON NULL,
  open_questions_json JSON NULL,
  commercial_state_json JSON NULL,
  last_user_message TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(tenant_id,conversation_id),
  INDEX idx_nivo_memory_updated(tenant_id,updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nivo_prospects(
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  conversation_id BIGINT UNSIGNED NOT NULL,
  contact_id BIGINT UNSIGNED NULL,
  product_interest VARCHAR(190) NULL,
  business_type VARCHAR(190) NULL,
  city VARCHAR(160) NULL,
  user_count VARCHAR(80) NULL,
  branch_count VARCHAR(80) NULL,
  needs_json JSON NULL,
  evaluated_plan VARCHAR(190) NULL,
  demo_url VARCHAR(500) NULL,
  demo_sent TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(80) NOT NULL DEFAULT 'new',
  metadata_json JSON NULL,
  next_follow_up_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_nivo_prospect_conversation(tenant_id,conversation_id),
  INDEX idx_nivo_prospect_status(tenant_id,status,updated_at),
  INDEX idx_nivo_prospect_followup(tenant_id,next_follow_up_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nivo_knowledge_chunks(
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  chunk_index INT UNSIGNED NOT NULL,
  title VARCHAR(255) NULL,
  content TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  content_hash CHAR(64) NOT NULL,
  embedding_json LONGTEXT NULL,
  embedding_model VARCHAR(120) NULL,
  source_updated_at DATETIME NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_nivo_chunk(tenant_id,source_id,chunk_index),
  INDEX idx_nivo_chunk_tenant_source(tenant_id,source_id),
  INDEX idx_nivo_chunk_hash(tenant_id,content_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nivo_followup_suggestions(
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  conversation_id BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(500) NULL,
  suggested_days INT UNSIGNED NULL,
  status ENUM('pending','accepted','dismissed') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_nivo_followup_suggestion(tenant_id,status,created_at),
  INDEX idx_nivo_followup_conversation(tenant_id,conversation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Omnichannel: additive upgrade, safe to execute again.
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
            attachment_index SMALLINT UNSIGNED NULL,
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

-- Account security, incidents and infrastructure for fresh installations.
CREATE TABLE account_authenticators (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    secret_envelope VARBINARY(255) NOT NULL,
    last_step BIGINT UNSIGNED NOT NULL,
    enrolled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_account_authenticator_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE account_recovery_codes (
    user_id BIGINT UNSIGNED NOT NULL,
    digest BINARY(32) NOT NULL,
    consumed_at DATETIME NULL,
    PRIMARY KEY (user_id,digest),
    CONSTRAINT fk_account_recovery_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE account_security_events (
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

-- Inbox message trace v1.
CREATE TABLE IF NOT EXISTS inbox_message_trace (
    tenant_id BIGINT UNSIGNED NOT NULL, message_id BIGINT UNSIGNED NOT NULL,
    sent_utc DATETIME NOT NULL, origin VARCHAR(24) NULL, source_name VARCHAR(160) NULL,
    template_name VARCHAR(160) NULL, historical TINYINT(1) NOT NULL DEFAULT 0,
    quoted_provider_id VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NULL, inbound_name VARCHAR(160) NULL,
    PRIMARY KEY(tenant_id,message_id),
    CONSTRAINT fk_inbox_trace_message FOREIGN KEY(message_id) REFERENCES messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inbox_message_stars (
    tenant_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, message_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(tenant_id,user_id,message_id),
    CONSTRAINT fk_inbox_star_message FOREIGN KEY(message_id) REFERENCES messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS inbox_message_delivery (
    tenant_id BIGINT UNSIGNED NOT NULL, message_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(16) NOT NULL, observed_utc DATETIME NOT NULL,
    PRIMARY KEY(tenant_id,message_id,status),
    CONSTRAINT fk_inbox_delivery_message FOREIGN KEY(message_id) REFERENCES messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- End Inbox message trace v1.

CREATE TABLE account_auth_attempts (
    scope BINARY(32) PRIMARY KEY,
    window_number BIGINT UNSIGNED NOT NULL,
    attempts INT UNSIGNED NOT NULL,
    INDEX idx_account_attempts_window (window_number)
) ENGINE=InnoDB;

CREATE TABLE account_security_policies (
    tenant_id BIGINT UNSIGNED PRIMARY KEY,
    required_roles JSON NOT NULL,
    CONSTRAINT fk_security_policy_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB;

-- Account authentication by WhatsApp.
CREATE TABLE IF NOT EXISTS account_whatsapp_methods (
    tenant_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
    preferred ENUM('totp','google','microsoft','whatsapp') NOT NULL DEFAULT 'totp',
    phone_envelope VARBINARY(255) NULL,
    PRIMARY KEY(tenant_id,user_id),
    FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS account_whatsapp_challenges (
    tenant_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
    purpose ENUM('setup','login') NOT NULL,
    binding_hash CHAR(64) CHARACTER SET ascii NULL,
    nonce CHAR(32) CHARACTER SET ascii NULL,
    digest BINARY(32) NULL, target_envelope VARBINARY(255) NULL,
    expires_at BIGINT UNSIGNED NOT NULL DEFAULT 0, resend_after BIGINT UNSIGNED NOT NULL DEFAULT 0,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    state ENUM('sending','accepted','failed','used') NOT NULL DEFAULT 'failed',
    PRIMARY KEY(tenant_id,user_id,purpose), KEY idx_wa_challenge_expiry(expires_at),
    FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE account_security_recoveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    tenant_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    case_reference VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_security_recovery_user (user_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE incident_services (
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

CREATE TABLE service_incidents (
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

CREATE TABLE service_incident_impacts (
    tenant_id BIGINT UNSIGNED NOT NULL,
    incident_id BIGINT UNSIGNED NOT NULL,
    service_id BIGINT UNSIGNED NOT NULL,
    impact ENUM('operational','degraded','partial','outage','maintenance') NOT NULL,
    PRIMARY KEY(tenant_id,incident_id,service_id),
    INDEX idx_incident_impact_service(tenant_id,service_id),
    CONSTRAINT fk_impact_incident FOREIGN KEY(tenant_id,incident_id) REFERENCES service_incidents(tenant_id,id),
    CONSTRAINT fk_impact_service FOREIGN KEY(tenant_id,service_id) REFERENCES incident_services(tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE service_incident_conversations (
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

CREATE TABLE service_incident_history (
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

CREATE TABLE infrastructure_monitors (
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
    target_config JSON NULL,
    category_id BIGINT UNSIGNED NULL,
    group_id BIGINT UNSIGNED NULL,
    notify_down TINYINT NOT NULL DEFAULT 1,
    notify_degraded TINYINT NOT NULL DEFAULT 1,
    notify_up TINYINT NOT NULL DEFAULT 1,
    state_changed_at DATETIME NULL,
    incident_alerts JSON NULL,
    INDEX idx_monitor_due(tenant_id,enabled,next_check_at,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE infrastructure_monitor_results (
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

CREATE TABLE infrastructure_agent_status (
    tenant_id BIGINT UNSIGNED NOT NULL,
    agent_code VARCHAR(64) NOT NULL,
    reported_epoch BIGINT UNSIGNED NOT NULL,
    received_at DATETIME NOT NULL,
    metrics_json JSON NOT NULL,
    PRIMARY KEY (tenant_id,agent_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE infrastructure_monitor_catalog (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    tenant_id BIGINT UNSIGNED NOT NULL,
    kind ENUM('product','category','group') NOT NULL,
    name VARCHAR(100) NOT NULL,
    recipients VARCHAR(600) NOT NULL DEFAULT '',
    archived_at DATETIME NULL,
    description VARCHAR(500) NOT NULL DEFAULT '',
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    recipient_user_ids JSON NULL,
    UNIQUE KEY uq_infra_catalog_name(tenant_id,kind,name),
    KEY idx_infra_catalog_active(tenant_id,kind,archived_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE channel_webhook_health (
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

CREATE TABLE account_recognized_devices (
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (user_id,token_hash),
    INDEX idx_recognized_expiry(expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE infrastructure_monitor_mail (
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
CREATE TABLE nivo_flows (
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

CREATE TABLE nivo_flow_versions (
    tenant_id BIGINT UNSIGNED NOT NULL,
    flow_id BIGINT UNSIGNED NOT NULL,
    number INT UNSIGNED NOT NULL,
    graph_json JSON NOT NULL,
    published_by BIGINT UNSIGNED NOT NULL,
    published_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id,flow_id,number),
    CONSTRAINT fk_nivo_version_flow FOREIGN KEY (tenant_id,flow_id) REFERENCES nivo_flows (tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE nivo_flow_channels (
    tenant_id BIGINT UNSIGNED NOT NULL,
    channel_id BIGINT UNSIGNED NOT NULL,
    flow_id BIGINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL,
    PRIMARY KEY (tenant_id,channel_id),
    KEY idx_nivo_flow_channel_version (tenant_id,flow_id,version),
    CONSTRAINT fk_nivo_channel_version FOREIGN KEY (tenant_id,flow_id,version) REFERENCES nivo_flow_versions (tenant_id,flow_id,number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE nivo_flow_runs (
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

CREATE TABLE nivo_flow_turns (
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

CREATE TABLE nivo_flow_usage (
    tenant_id BIGINT UNSIGNED NOT NULL,
    flow_id BIGINT UNSIGNED NOT NULL,
    day DATE NOT NULL,
    turns INT UNSIGNED NOT NULL DEFAULT 0,
    steps INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (tenant_id,flow_id,day),
    CONSTRAINT fk_nivo_usage_flow FOREIGN KEY (tenant_id,flow_id) REFERENCES nivo_flows (tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE nivo_flow_jobs (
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

-- WhatsApp Coexistence import queue. Payloads are sealed before acknowledgement.
CREATE TABLE IF NOT EXISTS meta_coexistence_inbox (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    channel_id BIGINT UNSIGNED NOT NULL,
    account_id VARCHAR(30) NOT NULL,
    phone_id VARCHAR(30) NOT NULL,
    topic VARCHAR(32) NOT NULL,
    event_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payload_ciphertext MEDIUMTEXT NULL,
    state ENUM('queued','done','blocked') NOT NULL DEFAULT 'queued',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    event_offset INT UNSIGNED NOT NULL DEFAULT 0,
    available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_coexistence_event(tenant_id,channel_id,event_key),
    KEY idx_coexistence_ready(state,available_at,id),
    CONSTRAINT fk_coexistence_inbox_channel FOREIGN KEY(channel_id) REFERENCES channels(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2.31.192 · Only conversation holds. Configuration lives in bot_profiles.
CREATE TABLE IF NOT EXISTS nivo_attention_state (
 tenant_id BIGINT UNSIGNED NOT NULL,
 conversation_id BIGINT UNSIGNED NOT NULL,
 reason VARCHAR(20) NOT NULL,
 until_utc DATETIME NULL,
 after_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(tenant_id,conversation_id),
 FOREIGN KEY(conversation_id) REFERENCES conversations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS nivo_attention_events (
 tenant_id BIGINT UNSIGNED NOT NULL,
 message_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,message_id),
 FOREIGN KEY(message_id) REFERENCES messages(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- NIVO media jobs.
CREATE TABLE IF NOT EXISTS nivo_media_jobs (
 tenant_id BIGINT UNSIGNED NOT NULL,
 message_id BIGINT UNSIGNED NOT NULL,
 asset_index INT UNSIGNED NOT NULL,
 asset_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 requested_by BIGINT UNSIGNED NULL,
 mode VARCHAR(16) NOT NULL,
 tasks VARCHAR(90) NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'queued',
 stage VARCHAR(24) NULL,
 result_cipher MEDIUMTEXT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,message_id,asset_index),
 INDEX idx_media_pending(state,created_at),
 CONSTRAINT fk_media_message FOREIGN KEY(message_id) REFERENCES messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2.31.196 followup delivery
CREATE TABLE IF NOT EXISTS conversation_followup_delivery (
    followup_id BIGINT UNSIGNED NOT NULL,
    tenant_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    due_utc DATETIME NOT NULL,
    medium ENUM('internal','email','whatsapp') NOT NULL,
    state ENUM('pending','processing','ready','seen','accepted','blocked','uncertain','cancelled') NOT NULL DEFAULT 'pending',
    updated_utc DATETIME NULL,
    PRIMARY KEY (followup_id,medium),
    KEY idx_followup_worker (state,due_utc),
    KEY idx_followup_recipient (tenant_id,user_id,state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v2.31.198 Threads public interactions.
CREATE TABLE IF NOT EXISTS threads_items (
 tenant_id BIGINT UNSIGNED NOT NULL, channel_id BIGINT UNSIGNED NOT NULL,
 provider_id VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 kind ENUM('post','reply','mention','published_reply') NOT NULL,
 root_id VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 username VARCHAR(120) NOT NULL DEFAULT '', permalink VARCHAR(512) NOT NULL DEFAULT '',
 body TEXT NULL, occurred_utc DATETIME NULL, deleted TINYINT(1) NOT NULL DEFAULT 0,
 conversation_id BIGINT UNSIGNED NULL, message_id BIGINT UNSIGNED NULL,
 replies_cursor VARCHAR(2048) CHARACTER SET ascii NULL, checked_utc DATETIME NULL,
 PRIMARY KEY(channel_id,provider_id),
 KEY idx_threads_tenant(tenant_id,channel_id,kind,occurred_utc,provider_id),
 KEY idx_threads_check(channel_id,kind,deleted,checked_utc,provider_id),
 KEY idx_threads_conversation(tenant_id,conversation_id,kind,deleted)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS threads_publications (
 channel_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
 request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 intent_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state ENUM('sending','published','rejected','uncertain') NOT NULL DEFAULT 'sending',
 provider_id VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NULL,
 created_utc DATETIME NOT NULL,
 PRIMARY KEY(channel_id,request_id), KEY idx_threads_publication_tenant(tenant_id,channel_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS threads_data_requests (
 confirmation CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 completed_utc DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- End Threads public interactions.

CREATE TABLE IF NOT EXISTS integration_event_sources (
 message_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL, integration_id BIGINT UNSIGNED NOT NULL, channel_id BIGINT UNSIGNED NOT NULL,
 operation VARCHAR(40) NOT NULL, receipt_key VARCHAR(72) CHARACTER SET ascii COLLATE ascii_bin NULL, recorded_at DATETIME(6) NOT NULL,
 KEY idx_event_source_owner(tenant_id,integration_id,channel_id,recorded_at,message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS outgoing_webhook_bindings (
 webhook_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 integration_id BIGINT UNSIGNED NOT NULL, channel_id BIGINT UNSIGNED NOT NULL,
 starts_at DATETIME(6) NOT NULL, created_by BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY uq_webhook_binding(tenant_id,integration_id,channel_id),
 CONSTRAINT fk_webhook_binding FOREIGN KEY(webhook_id) REFERENCES outgoing_webhooks(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS outgoing_webhook_deliveries (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, webhook_id BIGINT UNSIGNED NOT NULL,
 event_id CHAR(64) CHARACTER SET ascii NOT NULL, body_json TEXT NOT NULL,
 state ENUM('queued','delivered','failed','blocked') NOT NULL DEFAULT 'queued',
 attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0, available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 last_http SMALLINT UNSIGNED NULL, last_result VARCHAR(30) NULL, finished_at DATETIME NULL,
 UNIQUE KEY uq_webhook_event(webhook_id,event_id),
 KEY idx_webhook_due(state,available_at,id),
 CONSTRAINT fk_webhook_delivery FOREIGN KEY(webhook_id) REFERENCES outgoing_webhook_bindings(webhook_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Email API queue and immutable templates.
CREATE TABLE IF NOT EXISTS email_api_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL, integration_id BIGINT UNSIGNED NOT NULL,
 environment VARCHAR(12) NOT NULL, request_id CHAR(64) CHARACTER SET ascii NOT NULL,
 request_hash CHAR(64) CHARACTER SET ascii NOT NULL,
 identity_id CHAR(64) CHARACTER SET ascii NOT NULL, purpose VARCHAR(24) NOT NULL,
 state VARCHAR(24) NOT NULL DEFAULT 'queued', attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 payload MEDIUMTEXT NULL, available_at DATETIME NOT NULL, expires_at DATETIME NOT NULL,
 created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
 UNIQUE KEY uq_email_request (tenant_id,integration_id,environment,request_id),
 KEY idx_email_due (state,available_at,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS email_api_templates (
 tenant_id BIGINT UNSIGNED NOT NULL, integration_id BIGINT UNSIGNED NOT NULL,
 environment VARCHAR(12) NOT NULL, template_key VARCHAR(64) NOT NULL, version INT UNSIGNED NOT NULL,
 subject VARCHAR(250) NOT NULL, content MEDIUMTEXT NOT NULL, format VARCHAR(8) NOT NULL,
 PRIMARY KEY (tenant_id,integration_id,environment,template_key,version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS email_api_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_row_id BIGINT UNSIGNED NOT NULL,
 state VARCHAR(24) NOT NULL, occurred_at DATETIME(6) NOT NULL, evidence_ciphertext TEXT NULL,
 KEY idx_email_event_request (request_row_id,id),
 CONSTRAINT fk_email_event_request FOREIGN KEY (request_row_id) REFERENCES email_api_requests(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inbox_saved_views (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 owner_id BIGINT UNSIGNED NOT NULL, team_id BIGINT UNSIGNED NULL, name VARCHAR(80) NOT NULL,
 visibility ENUM('personal','team','company') NOT NULL DEFAULT 'personal', filters JSON NOT NULL,
 position INT UNSIGNED NOT NULL,
 INDEX idx_inbox_saved_scope(tenant_id,position,id),
 FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 FOREIGN KEY(owner_id) REFERENCES users(id) ON DELETE CASCADE,
 FOREIGN KEY(team_id) REFERENCES teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
