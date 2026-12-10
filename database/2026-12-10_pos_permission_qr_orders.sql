-- QR Orders permission (QR Orders tile on the home screen and QR Orders button on Ordering).
-- Each existing role gets the same access it has for New Transaction, so nobody loses
-- the QR inbox on upgrade. Change it per role in Settings > User Roles > POS Pages.
-- Opening Settings > User Roles also creates these rows automatically.
INSERT INTO `tbl_pos_permissions` (
  `permission_group`,
  `permission_key`,
  `permission_name`,
  `description`,
  `is_locked`,
  `is_developer_only`,
  `is_active`,
  `sort_order`
) VALUES
  ('routes', 'qrOrders', 'QR Orders', 'QR Orders button and inbox (accept guest QR orders).', 0, 0, 1, 65)
ON DUPLICATE KEY UPDATE
  `permission_name` = VALUES(`permission_name`),
  `description` = VALUES(`description`),
  `is_active` = 1,
  `sort_order` = VALUES(`sort_order`);

INSERT IGNORE INTO `tbl_pos_role_permissions` (`role_id`, `permission_id`, `can_access`)
SELECT rp.`role_id`, qr.`id`, rp.`can_access`
FROM `tbl_pos_role_permissions` rp
INNER JOIN `tbl_pos_permissions` nt
  ON nt.`id` = rp.`permission_id`
 AND nt.`permission_group` = 'routes'
 AND nt.`permission_key` = 'newTransaction'
INNER JOIN `tbl_pos_permissions` qr
  ON qr.`permission_group` = 'routes'
 AND qr.`permission_key` = 'qrOrders';
