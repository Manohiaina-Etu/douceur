CREATE TABLE IF NOT EXISTS orders_status_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id INT UNSIGNED NOT NULL,
    old_status VARCHAR(30) NULL,
    new_status VARCHAR(30) NOT NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_order_status_history_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_order_status_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_order_status_history_old CHECK (old_status IS NULL OR old_status IN ('draft', 'en_attente', 'en_preparation', 'prete', 'livree', 'annulee')),
    CONSTRAINT chk_order_status_history_new CHECK (new_status IN ('draft', 'en_attente', 'en_preparation', 'prete', 'livree', 'annulee'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_orders_status_history_order_id_created_at
ON orders_status_history(order_id, created_at, id);

ALTER TABLE orders
DROP CONSTRAINT chk_orders_status,
ADD CONSTRAINT chk_orders_status CHECK (status IN ('draft', 'en_attente', 'en_preparation', 'prete', 'livree', 'annulee'));
