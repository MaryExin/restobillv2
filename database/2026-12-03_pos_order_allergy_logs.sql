-- Select the existing POS database. Existing records are preserved.
-- submission rows retain a QR guest's declaration; current rows are append-only
-- snapshots after acceptance or a POS edit. NULL means the allergy field was cleared.
-- Input declarations are limited to 1000 characters; snapshots may combine batches.
CREATE TABLE IF NOT EXISTS tbl_pos_order_allergy_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_code VARCHAR(255) NOT NULL,
    unit_code VARCHAR(255) NOT NULL,
    transaction_id BIGINT UNSIGNED NULL,
    qr_order_id CHAR(36) NULL,
    source ENUM('QR','POS') NOT NULL,
    event_type ENUM('submission','current') NOT NULL,
    customer_name VARCHAR(120) NULL,
    allergy_notes MEDIUMTEXT NULL,
    recorded_by VARCHAR(100) NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_allergy_qr_event (qr_order_id,event_type),
    KEY ix_allergy_transaction (category_code,unit_code,transaction_id,event_type,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
