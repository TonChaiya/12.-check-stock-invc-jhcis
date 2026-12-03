CREATE TABLE IF NOT EXISTS drug_code_maps (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    working_code VARCHAR(100) NOT NULL,
    drugcode VARCHAR(100) NOT NULL,
    drug_name VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_working_code (working_code),
    UNIQUE KEY uq_drugcode (drugcode),
    KEY idx_drug_name (drug_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;

CREATE TABLE IF NOT EXISTS jhcis_mapping_exclusions (
    drugcode VARCHAR(100) NOT NULL PRIMARY KEY,
    drug_name VARCHAR(255) NOT NULL,
    reason VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;

CREATE TABLE IF NOT EXISTS comparison_batches (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invc_filename VARCHAR(255) NOT NULL,
    jhcis_filename VARCHAR(255) NOT NULL,
    invc_rows INT UNSIGNED NOT NULL DEFAULT 0,
    jhcis_rows INT UNSIGNED NOT NULL DEFAULT 0,
    imported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_imported_at (imported_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;

CREATE TABLE IF NOT EXISTS invc_stock_rows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id BIGINT UNSIGNED NOT NULL,
    working_code VARCHAR(100) NOT NULL,
    qty_on_hand DECIMAL(20,4) NOT NULL DEFAULT 0,
    packing DECIMAL(20,4) NOT NULL DEFAULT 0,
    sum_qty DECIMAL(20,4) NOT NULL DEFAULT 0,
    source_row INT UNSIGNED NOT NULL,
    CONSTRAINT fk_invc_batch FOREIGN KEY (batch_id) REFERENCES comparison_batches(id) ON DELETE CASCADE,
    KEY idx_invc_batch_code (batch_id, working_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;

CREATE TABLE IF NOT EXISTS jhcis_stock_rows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id BIGINT UNSIGNED NOT NULL,
    drugcode VARCHAR(100) NOT NULL,
    qty1 DECIMAL(20,4) NOT NULL DEFAULT 0,
    packing DECIMAL(20,4) NOT NULL DEFAULT 0,
    sum_qty DECIMAL(20,4) NOT NULL DEFAULT 0,
    source_row INT UNSIGNED NOT NULL,
    CONSTRAINT fk_jhcis_batch FOREIGN KEY (batch_id) REFERENCES comparison_batches(id) ON DELETE CASCADE,
    KEY idx_jhcis_batch_code (batch_id, drugcode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;

CREATE TABLE IF NOT EXISTS comparison_drafts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    status ENUM('draft','processed') NOT NULL DEFAULT 'draft',
    invc_source_name VARCHAR(255) NULL,
    invc_rows INT UNSIGNED NOT NULL DEFAULT 0,
    invc_loaded_at DATETIME NULL,
    jhcis_source_type ENUM('excel','database') NULL,
    jhcis_source_name VARCHAR(255) NULL,
    jhcis_rows INT UNSIGNED NOT NULL DEFAULT 0,
    jhcis_loaded_at DATETIME NULL,
    processed_batch_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_draft_status (status, id),
    CONSTRAINT fk_draft_batch FOREIGN KEY (processed_batch_id) REFERENCES comparison_batches(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;

CREATE TABLE IF NOT EXISTS invc_draft_rows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    draft_id BIGINT UNSIGNED NOT NULL,
    working_code VARCHAR(100) NOT NULL,
    qty_on_hand DECIMAL(20,4) NOT NULL DEFAULT 0,
    packing DECIMAL(20,4) NOT NULL DEFAULT 0,
    sum_qty DECIMAL(20,4) NOT NULL DEFAULT 0,
    source_row INT UNSIGNED NOT NULL,
    CONSTRAINT fk_invc_draft FOREIGN KEY (draft_id) REFERENCES comparison_drafts(id) ON DELETE CASCADE,
    KEY idx_invc_draft_code (draft_id, working_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;

CREATE TABLE IF NOT EXISTS jhcis_draft_rows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    draft_id BIGINT UNSIGNED NOT NULL,
    drugcode VARCHAR(100) NOT NULL,
    drug_name VARCHAR(255) NULL,
    drug_type VARCHAR(2) NULL,
    qty1 DECIMAL(20,4) NOT NULL DEFAULT 0,
    packing DECIMAL(20,4) NOT NULL DEFAULT 0,
    sum_qty DECIMAL(20,4) NOT NULL DEFAULT 0,
    source_row INT UNSIGNED NOT NULL,
    CONSTRAINT fk_jhcis_draft FOREIGN KEY (draft_id) REFERENCES comparison_drafts(id) ON DELETE CASCADE,
    KEY idx_jhcis_draft_code (draft_id, drugcode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;

CREATE TABLE IF NOT EXISTS jhcis_previews (
    token CHAR(64) PRIMARY KEY,
    source_label VARCHAR(255) NOT NULL,
    row_count INT UNSIGNED NOT NULL DEFAULT 0,
    total_sum_qty DECIMAL(24,4) NOT NULL DEFAULT 0,
    negative_count INT UNSIGNED NOT NULL DEFAULT 0,
    fetched_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    KEY idx_preview_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;

CREATE TABLE IF NOT EXISTS jhcis_preview_rows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    preview_token CHAR(64) NOT NULL,
    drugcode VARCHAR(100) NOT NULL,
    drug_name VARCHAR(255) NULL,
    drug_type VARCHAR(2) NOT NULL,
    qty1 DECIMAL(20,4) NOT NULL DEFAULT 0,
    packing DECIMAL(20,4) NOT NULL DEFAULT 0,
    sum_qty DECIMAL(20,4) NOT NULL DEFAULT 0,
    source_row INT UNSIGNED NOT NULL,
    CONSTRAINT fk_preview_rows FOREIGN KEY (preview_token) REFERENCES jhcis_previews(token) ON DELETE CASCADE,
    KEY idx_preview_code (preview_token, drugcode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;
