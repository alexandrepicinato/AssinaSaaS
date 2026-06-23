CREATE DATABASE IF NOT EXISTS assinaturas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE assinaturas;

CREATE TABLE plans (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(80) NOT NULL UNIQUE,
    monthly_signature_limit INT NOT NULL DEFAULT 10 COMMENT '-1 = ilimitado',
    price_cents INT NOT NULL DEFAULT 0,
    description TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE modules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(80) NOT NULL UNIQUE,
    description TEXT NULL,
    monthly_price_cents INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    plan_id BIGINT UNSIGNED NULL,
    name VARCHAR(160) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('customer','admin') NOT NULL DEFAULT 'customer',
    status ENUM('active','suspended') NOT NULL DEFAULT 'active',
    monthly_signature_limit_override INT NULL COMMENT 'NULL = usa plano; -1 = ilimitado',
    premium_until DATE NULL,
    barter_enabled TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'liberado por permuta/acordo manual',
    barter_notes TEXT NULL,
    admin_notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE SET NULL,
    INDEX idx_users_role (role),
    INDEX idx_users_status (status),
    INDEX idx_users_plan (plan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_modules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    module_id BIGINT UNSIGNED NOT NULL,
    granted_by BIGINT UNSIGNED NULL,
    expires_at DATE NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_module (user_id, module_id),
    CONSTRAINT fk_user_modules_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_modules_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_modules_admin FOREIGN KEY (granted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    creator_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(220) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    status ENUM('draft','pending','signed','cancelled') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_documents_creator FOREIGN KEY (creator_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_documents_creator (creator_id),
    INDEX idx_documents_status (status),
    INDEX idx_documents_sha256 (sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE signers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(160) NOT NULL,
    email VARCHAR(190) NOT NULL,
    document_number VARCHAR(40) NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    status ENUM('pending','signed','cancelled') NOT NULL DEFAULT 'pending',
    signed_name VARCHAR(160) NULL,
    signed_document_number VARCHAR(40) NULL,
    signature_type ENUM('drawn','typed') NULL,
    signature_data MEDIUMTEXT NULL,
    document_hash_at_sign CHAR(64) NULL,
    signed_ip VARCHAR(45) NULL,
    signed_user_agent VARCHAR(500) NULL,
    signed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_signers_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    INDEX idx_signers_document (document_id),
    INDEX idx_signers_email (email),
    INDEX idx_signers_status (status),
    INDEX idx_signers_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event VARCHAR(80) NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    document_id BIGINT UNSIGNED NULL,
    signer_id BIGINT UNSIGNED NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent VARCHAR(500) NOT NULL,
    payload_json LONGTEXT NOT NULL,
    previous_hash CHAR(64) NULL,
    event_hash CHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_document (document_id),
    INDEX idx_audit_signer (signer_id),
    INDEX idx_audit_event (event),
    INDEX idx_audit_hash (event_hash),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_audit_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE SET NULL,
    CONSTRAINT fk_audit_signer FOREIGN KEY (signer_id) REFERENCES signers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO plans (name, slug, monthly_signature_limit, price_cents, description, is_active) VALUES
('Free', 'free', 10, 0, 'Plano gratuito com 10 assinaturas por mês.', 1),
('Premium 100', 'premium-100', 100, 4900, 'Plano premium com 100 assinaturas por mês.', 1),
('Business Ilimitado', 'business-ilimitado', -1, 14900, 'Plano empresarial sem limite mensal operacional.', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), monthly_signature_limit = VALUES(monthly_signature_limit), price_cents = VALUES(price_cents), description = VALUES(description), is_active = VALUES(is_active);

INSERT INTO modules (name, slug, description, monthly_price_cents, is_active) VALUES
('Marca branca', 'white-label', 'Permite usar nome visual próprio do cliente.', 2900, 1),
('Auditoria avançada', 'auditoria-avancada', 'Relatórios e exportação de evidências.', 3900, 1),
('API de assinatura', 'api-assinatura', 'Módulo futuro para integração via API.', 5900, 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), monthly_price_cents = VALUES(monthly_price_cents), is_active = VALUES(is_active);
