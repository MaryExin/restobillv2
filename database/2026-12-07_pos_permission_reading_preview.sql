-- X/Z Reading Preview permission (Preview button + transaction drill-down).
-- No role gets it by default; enable it per role in Settings > User Roles.
-- Developer sessions always have it. Saving User Roles also creates this row.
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
  ('reading', 'readingPreview', 'X/Z Reading Preview', 'Preview X/Z reading and view its transactions before printing.', 0, 0, 1, 230)
ON DUPLICATE KEY UPDATE
  `permission_name` = VALUES(`permission_name`),
  `description` = VALUES(`description`),
  `is_active` = 1,
  `sort_order` = VALUES(`sort_order`);
