import tempfile
import unittest
from pathlib import Path

from build_schema import extract, order_create_runs


class SchemaExportTests(unittest.TestCase):
    def test_show_create_child_is_importable_before_alphabetical_parent(self):
        with tempfile.TemporaryDirectory() as directory:
            source = Path(directory) / "input.sql"
            source.write_text("""CREATE TABLE `child` (
  `id` int NOT NULL,
  `parent_id` int,
  FOREIGN KEY (`parent_id`) REFERENCES `parent` (`id`)
) ENGINE=InnoDB;
CREATE TABLE `parent` (
  `id` int NOT NULL AUTO_INCREMENT,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=937;
INSERT INTO `parent` VALUES (935);
CREATE TRIGGER `private_trigger` BEFORE INSERT ON `parent` FOR EACH ROW SET @private=1;
""")
            sql, metadata = extract(source)
            self.assertLess(sql.index('CREATE TABLE `parent`'), sql.index('CREATE TABLE `child`'))
            self.assertIn('AUTO_INCREMENT=1', sql)
            self.assertNotIn('937', sql)
            self.assertNotIn('INSERT INTO', sql)
            self.assertNotIn('private_trigger', sql)
            self.assertEqual(metadata['statementCount'], 2)

    def test_legacy_alter_boundaries_and_self_references_are_preserved(self):
        statements = [
            'CREATE TABLE `parent` (`id` int);',
            'ALTER TABLE `parent` ADD PRIMARY KEY (`id`);',
            'CREATE TABLE `child` (`id` int, FOREIGN KEY (`id`) REFERENCES `parent` (`id`));',
            'CREATE TABLE `self` (`id` int, FOREIGN KEY (`id`) REFERENCES `self` (`id`));',
        ]
        self.assertEqual(order_create_runs(statements), statements)

    def test_cycles_require_review_instead_of_silently_disabling_integrity(self):
        with self.assertRaisesRegex(ValueError, 'Cyclic inline foreign keys'):
            order_create_runs([
                'CREATE TABLE `a` (`id` int, FOREIGN KEY (`id`) REFERENCES `b` (`id`));',
                'CREATE TABLE `b` (`id` int, FOREIGN KEY (`id`) REFERENCES `a` (`id`));',
            ])


if __name__ == '__main__':
    unittest.main()
