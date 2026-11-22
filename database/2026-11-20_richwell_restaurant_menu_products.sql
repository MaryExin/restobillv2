-- =====================================================================
-- Richwell restaurant menu products (2026-11-20)
-- Adds the 51 items of the printed "Restaurant Menu" handout (pages 1-7):
-- appetizers, soups, salads, main courses, desserts, wine, juices,
-- cocktails, beer & soda, coffee & tea, American / Continental / Filipino
-- breakfast. Each item is priced for its category's sales types plus DINE IN.
-- Also sets CORONA EXTRA to the menu price (PHP 325, was 185) and makes it
-- orderable in DINE IN.
-- Safe to re-run: products are skipped when the product_id or item_name
-- already exists, price rows when that product/pricing code already exists.
-- Requires 2026-11-09_richwell_hotel_seed.sql (pricing codes PC-...).
-- =====================================================================

START TRANSACTION;

-- Products
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-2d8f9ee407bb', 'Richwell', 'BU-24cae516f663', 'ALL', 'APPETIZERS', NULL, 'CLASSIC BEEF CARPACCIO', 'CLASSIC BEEF CARPACCIO', 'PLATE', '', 'BR-RICHWELL', '', '', 358, 895, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-2d8f9ee407bb' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC BEEF CARPACCIO'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-c6a0f136c90f', 'Richwell', 'BU-24cae516f663', 'ALL', 'APPETIZERS', NULL, 'PAN-SEARED FOIE GRAS', 'PAN-SEARED FOIE GRAS', 'PLATE', '', 'BR-RICHWELL', '', '', 598, 1495, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c6a0f136c90f' OR LOWER(TRIM(item_name)) = LOWER('PAN-SEARED FOIE GRAS'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-c2b470d1f0e4', 'Richwell', 'BU-24cae516f663', 'ALL', 'APPETIZERS', NULL, 'SEARED HOKKAIDO SCALLOPS', 'SEARED HOKKAIDO SCALLOPS', 'PLATE', '', 'BR-RICHWELL', '', '', 460, 1150, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c2b470d1f0e4' OR LOWER(TRIM(item_name)) = LOWER('SEARED HOKKAIDO SCALLOPS'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-ef821127bbc0', 'Richwell', 'BU-24cae516f663', 'ALL', 'APPETIZERS', NULL, 'TUNA TARTARE WITH AVOCADO', 'TUNA TARTARE WITH AVOCADO', 'PLATE', '', 'BR-RICHWELL', '', '', 318, 795, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-ef821127bbc0' OR LOWER(TRIM(item_name)) = LOWER('TUNA TARTARE WITH AVOCADO'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-749a09e330e4', 'Richwell', 'BU-24cae516f663', 'ALL', 'SOUPS & SALADS', 'SOUP', 'CREAM OF ASPARAGUS VELOUTE', 'CREAM OF ASPARAGUS VELOUTE', 'BOWL', '', 'BR-RICHWELL', '', '', 218, 545, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-749a09e330e4' OR LOWER(TRIM(item_name)) = LOWER('CREAM OF ASPARAGUS VELOUTE'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-5b76331e423e', 'Richwell', 'BU-24cae516f663', 'ALL', 'SOUPS & SALADS', 'SOUP', 'EXTRA TUNA (50G)', 'EXTRA TUNA (50G)', 'BOWL', '', 'BR-RICHWELL', '', '', 358, 895, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-5b76331e423e' OR LOWER(TRIM(item_name)) = LOWER('EXTRA TUNA (50G)'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-0afa97e41829', 'Richwell', 'BU-24cae516f663', 'ALL', 'SOUPS & SALADS', 'SOUP', 'FRENCH ONION SOUP GRATINEE', 'FRENCH ONION SOUP GRATINEE', 'BOWL', '', 'BR-RICHWELL', '', '', 238, 595, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-0afa97e41829' OR LOWER(TRIM(item_name)) = LOWER('FRENCH ONION SOUP GRATINEE'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-07dd03cfc1f8', 'Richwell', 'BU-24cae516f663', 'ALL', 'SOUPS & SALADS', 'SOUP', 'WILD MUSHROOM TRUFFLE SOUP', 'WILD MUSHROOM TRUFFLE SOUP', 'BOWL', '', 'BR-RICHWELL', '', '', 278, 695, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-07dd03cfc1f8' OR LOWER(TRIM(item_name)) = LOWER('WILD MUSHROOM TRUFFLE SOUP'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-07645f614591', 'Richwell', 'BU-24cae516f663', 'ALL', 'SOUPS & SALADS', 'SALAD', 'BURRATA AND HEIRLOOM TOMATO SALAD', 'BURRATA AND HEIRLOOM TOMATO SALAD', 'PLATE', '', 'BR-RICHWELL', '', '', 358, 895, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-07645f614591' OR LOWER(TRIM(item_name)) = LOWER('BURRATA AND HEIRLOOM TOMATO SALAD'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-edc34b442dde', 'Richwell', 'BU-24cae516f663', 'ALL', 'SOUPS & SALADS', 'SALAD', 'CLASSIC CAESAR SALAD', 'CLASSIC CAESAR SALAD', 'PLATE', '', 'BR-RICHWELL', '', '', 238, 595, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-edc34b442dde' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC CAESAR SALAD'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-61ce653d605a', 'Richwell', 'BU-24cae516f663', 'ALL', 'SOUPS & SALADS', 'SALAD', 'ROASTED BEETROOT AND GOAT CHEESE SALAD', 'ROASTED BEETROOT AND GOAT CHEESE SALAD', 'PLATE', '', 'BR-RICHWELL', '', '', 278, 695, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-61ce653d605a' OR LOWER(TRIM(item_name)) = LOWER('ROASTED BEETROOT AND GOAT CHEESE SALAD'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-105e1eb51d9b', 'Richwell', 'BU-24cae516f663', 'ALL', 'SOUPS & SALADS', 'SALAD', 'SEARED TUNA NICOISE SALAD', 'SEARED TUNA NICOISE SALAD', 'PLATE', '', 'BR-RICHWELL', '', '', 398, 995, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-105e1eb51d9b' OR LOWER(TRIM(item_name)) = LOWER('SEARED TUNA NICOISE SALAD'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-d2d56a84dc27', 'Richwell', 'BU-24cae516f663', 'ALL', 'MAINS', 'CHICKEN', 'GARLIC HERB ROASTED CHICKEN SUPREME', 'GARLIC HERB ROASTED CHICKEN SUPREME', 'PLATE', '', 'BR-RICHWELL', '', '', 478, 1195, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-d2d56a84dc27' OR LOWER(TRIM(item_name)) = LOWER('GARLIC HERB ROASTED CHICKEN SUPREME'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-575cea9380bb', 'Richwell', 'BU-24cae516f663', 'ALL', 'MAINS', 'BEEF', 'GRILLED ANGUS BEEF TENDERLOIN', 'GRILLED ANGUS BEEF TENDERLOIN', 'PLATE', '', 'BR-RICHWELL', '', '', 998, 2495, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-575cea9380bb' OR LOWER(TRIM(item_name)) = LOWER('GRILLED ANGUS BEEF TENDERLOIN'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-ae07fc484df5', 'Richwell', 'BU-24cae516f663', 'ALL', 'MAINS', 'LAMB', 'HERB-CRUSTED RACK OF LAMB', 'HERB-CRUSTED RACK OF LAMB', 'PLATE', '', 'BR-RICHWELL', '', '', 918, 2295, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-ae07fc484df5' OR LOWER(TRIM(item_name)) = LOWER('HERB-CRUSTED RACK OF LAMB'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-5317c64e3861', 'Richwell', 'BU-24cae516f663', 'ALL', 'MAINS', 'SEAFOOD', 'PAN-SEARED ATLANTIC SALMON', 'PAN-SEARED ATLANTIC SALMON', 'PLATE', '', 'BR-RICHWELL', '', '', 598, 1495, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-5317c64e3861' OR LOWER(TRIM(item_name)) = LOWER('PAN-SEARED ATLANTIC SALMON'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-e6a674891601', 'Richwell', 'BU-24cae516f663', 'ALL', 'DESSERTS', NULL, 'CLASSIC ITALIAN TIRAMISU', 'CLASSIC ITALIAN TIRAMISU', 'SERVING', '', 'BR-RICHWELL', '', '', 210, 525, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e6a674891601' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC ITALIAN TIRAMISU'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-9d1cf806dd06', 'Richwell', 'BU-24cae516f663', 'ALL', 'DESSERTS', NULL, 'CLASSIC VANILLA BEAN CREME BRULEE', 'CLASSIC VANILLA BEAN CREME BRULEE', 'SERVING', '', 'BR-RICHWELL', '', '', 198, 495, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d1cf806dd06' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC VANILLA BEAN CREME BRULEE'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-e3e4e1938df6', 'Richwell', 'BU-24cae516f663', 'ALL', 'DESSERTS', NULL, 'TROPICAL MANGO PANNA COTTA', 'TROPICAL MANGO PANNA COTTA', 'SERVING', '', 'BR-RICHWELL', '', '', 190, 475, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e3e4e1938df6' OR LOWER(TRIM(item_name)) = LOWER('TROPICAL MANGO PANNA COTTA'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-77fef7791506', 'Richwell', 'BU-24cae516f663', 'ALL', 'DESSERTS', NULL, 'VALRHONA CHOCOLATE FONDANT', 'VALRHONA CHOCOLATE FONDANT', 'SERVING', '', 'BR-RICHWELL', '', '', 238, 595, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-77fef7791506' OR LOWER(TRIM(item_name)) = LOWER('VALRHONA CHOCOLATE FONDANT'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-6d443882edeb', 'Richwell', 'BU-24cae516f663', 'ALL', 'WINE', NULL, 'CLOUDY BAY SAUVIGNON BLANC', 'CLOUDY BAY SAUVIGNON BLANC', 'BOTTLE', '', 'BR-RICHWELL', '', '', 1700, 4250, 'Yes', '', '', 'No', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6d443882edeb' OR LOWER(TRIM(item_name)) = LOWER('CLOUDY BAY SAUVIGNON BLANC'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-b057b59b1122', 'Richwell', 'BU-24cae516f663', 'ALL', 'WINE', NULL, 'LOUIS JADOT CHABLIS CHARDONNAY', 'LOUIS JADOT CHABLIS CHARDONNAY', 'BOTTLE', '', 'BR-RICHWELL', '', '', 1980, 4950, 'Yes', '', '', 'No', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b057b59b1122' OR LOWER(TRIM(item_name)) = LOWER('LOUIS JADOT CHABLIS CHARDONNAY'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-f129fc23f79f', 'Richwell', 'BU-24cae516f663', 'ALL', 'WINE', NULL, 'MARCHESI ANTINORI PEPPOLI CHIANTI CLASSICO', 'MARCHESI ANTINORI PEPPOLI CHIANTI CLASSICO', 'BOTTLE', '', 'BR-RICHWELL', '', '', 1860, 4650, 'Yes', '', '', 'No', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-f129fc23f79f' OR LOWER(TRIM(item_name)) = LOWER('MARCHESI ANTINORI PEPPOLI CHIANTI CLASSICO'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-39c27b4035cd', 'Richwell', 'BU-24cae516f663', 'ALL', 'WINE', NULL, 'PENFOLDS BIN 28 SHIRAZ', 'PENFOLDS BIN 28 SHIRAZ', 'BOTTLE', '', 'BR-RICHWELL', '', '', 2100, 5250, 'Yes', '', '', 'No', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-39c27b4035cd' OR LOWER(TRIM(item_name)) = LOWER('PENFOLDS BIN 28 SHIRAZ'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-a882345ebcd0', 'Richwell', 'BU-24cae516f663', 'ALL', 'JUICES & SHAKES', NULL, 'FRESH WATERMELON JUICE', 'FRESH WATERMELON JUICE', 'GLASS', '', 'BR-RICHWELL', '', '', 110, 275, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-a882345ebcd0' OR LOWER(TRIM(item_name)) = LOWER('FRESH WATERMELON JUICE'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-c5f3cbb96cfe', 'Richwell', 'BU-24cae516f663', 'ALL', 'JUICES & SHAKES', NULL, 'FRESHLY SQUEEZED ORANGE JUICE', 'FRESHLY SQUEEZED ORANGE JUICE', 'GLASS', '', 'BR-RICHWELL', '', '', 118, 295, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c5f3cbb96cfe' OR LOWER(TRIM(item_name)) = LOWER('FRESHLY SQUEEZED ORANGE JUICE'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-505b703e0efe', 'Richwell', 'BU-24cae516f663', 'ALL', 'JUICES & SHAKES', NULL, 'PINEAPPLE AND MINT REFRESHER', 'PINEAPPLE AND MINT REFRESHER', 'GLASS', '', 'BR-RICHWELL', '', '', 118, 295, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-505b703e0efe' OR LOWER(TRIM(item_name)) = LOWER('PINEAPPLE AND MINT REFRESHER'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-369fa7f39a17', 'Richwell', 'BU-24cae516f663', 'ALL', 'JUICES & SHAKES', NULL, 'TROPICAL FRESH MANGO JUICE', 'TROPICAL FRESH MANGO JUICE', 'GLASS', '', 'BR-RICHWELL', '', '', 130, 325, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-369fa7f39a17' OR LOWER(TRIM(item_name)) = LOWER('TROPICAL FRESH MANGO JUICE'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-29d7fb5b3ea0', 'Richwell', 'BU-24cae516f663', 'ALL', 'COCKTAILS', NULL, 'CLASSIC MARGARITA', 'CLASSIC MARGARITA', 'GLASS', '', 'BR-RICHWELL', '', '', 198, 495, 'Yes', '', '', 'No', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-29d7fb5b3ea0' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC MARGARITA'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-6ef03a6f1038', 'Richwell', 'BU-24cae516f663', 'ALL', 'COCKTAILS', NULL, 'CLASSIC MOJITO', 'CLASSIC MOJITO', 'GLASS', '', 'BR-RICHWELL', '', '', 190, 475, 'Yes', '', '', 'No', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6ef03a6f1038' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC MOJITO'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-1d4c5d553a1a', 'Richwell', 'BU-24cae516f663', 'ALL', 'COCKTAILS', NULL, 'CLASSIC OLD FASHIONED', 'CLASSIC OLD FASHIONED', 'GLASS', '', 'BR-RICHWELL', '', '', 238, 595, 'Yes', '', '', 'No', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-1d4c5d553a1a' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC OLD FASHIONED'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-9d043eb35b39', 'Richwell', 'BU-24cae516f663', 'ALL', 'COCKTAILS', NULL, 'ESPRESSO MARTINI', 'ESPRESSO MARTINI', 'GLASS', '', 'BR-RICHWELL', '', '', 218, 545, 'Yes', '', '', 'No', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d043eb35b39' OR LOWER(TRIM(item_name)) = LOWER('ESPRESSO MARTINI'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-0e57c35edced', 'Richwell', 'BU-24cae516f663', 'ALL', 'SOFT DRINKS & WATER', NULL, 'COCA-COLA ORIGINAL TASTE', 'COCA-COLA ORIGINAL TASTE', 'CAN', '', 'BR-RICHWELL', '', '', 66, 165, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-0e57c35edced' OR LOWER(TRIM(item_name)) = LOWER('COCA-COLA ORIGINAL TASTE'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-c739d1c3d0a9', 'Richwell', 'BU-24cae516f663', 'ALL', 'BEER', NULL, 'HEINEKEN ORIGINAL LAGER', 'HEINEKEN ORIGINAL LAGER', 'BOTTLE', '', 'BR-RICHWELL', '', '', 118, 295, 'Yes', '', '', 'No', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c739d1c3d0a9' OR LOWER(TRIM(item_name)) = LOWER('HEINEKEN ORIGINAL LAGER'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-3ce4507ffb95', 'Richwell', 'BU-24cae516f663', 'ALL', 'SOFT DRINKS & WATER', NULL, 'SPRITE LEMON-LIME SODA', 'SPRITE LEMON-LIME SODA', 'CAN', '', 'BR-RICHWELL', '', '', 66, 165, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ce4507ffb95' OR LOWER(TRIM(item_name)) = LOWER('SPRITE LEMON-LIME SODA'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-9dcd4c2b82ab', 'Richwell', 'BU-24cae516f663', 'ALL', 'COFFEE & TEA', NULL, 'CHAMOMILE HERBAL TEA', 'CHAMOMILE HERBAL TEA', 'CUP', '', 'BR-RICHWELL', '', '', 106, 265, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9dcd4c2b82ab' OR LOWER(TRIM(item_name)) = LOWER('CHAMOMILE HERBAL TEA'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-50005858e1bc', 'Richwell', 'BU-24cae516f663', 'ALL', 'COFFEE & TEA', NULL, 'CLASSIC CAFFE AMERICANO', 'CLASSIC CAFFE AMERICANO', 'CUP', '', 'BR-RICHWELL', '', '', 98, 245, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-50005858e1bc' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC CAFFE AMERICANO'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-7870a0e68519', 'Richwell', 'BU-24cae516f663', 'ALL', 'COFFEE & TEA', NULL, 'CLASSIC CAFFE LATTE', 'CLASSIC CAFFE LATTE', 'CUP', '', 'BR-RICHWELL', '', '', 118, 295, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-7870a0e68519' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC CAFFE LATTE'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-3ffda64d1f5a', 'Richwell', 'BU-24cae516f663', 'ALL', 'COFFEE & TEA', NULL, 'ENGLISH BREAKFAST TEA', 'ENGLISH BREAKFAST TEA', 'CUP', '', 'BR-RICHWELL', '', '', 98, 245, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ffda64d1f5a' OR LOWER(TRIM(item_name)) = LOWER('ENGLISH BREAKFAST TEA'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-6affa056528a', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'BUTTERMILK PANCAKE BREAKFAST', 'BUTTERMILK PANCAKE BREAKFAST', 'PLATE', '', 'BR-RICHWELL', '', '', 278, 695, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6affa056528a' OR LOWER(TRIM(item_name)) = LOWER('BUTTERMILK PANCAKE BREAKFAST'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-25551e034113', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'CLASSIC AMERICAN BREAKFAST', 'CLASSIC AMERICAN BREAKFAST', 'PLATE', '', 'BR-RICHWELL', '', '', 318, 795, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-25551e034113' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC AMERICAN BREAKFAST'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-b5db28dddb8c', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'CLASSIC EGGS BENEDICT', 'CLASSIC EGGS BENEDICT', 'PLATE', '', 'BR-RICHWELL', '', '', 358, 895, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b5db28dddb8c' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC EGGS BENEDICT'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-b75fa8e7199a', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'PREMIUM STEAK AND EGGS BREAKFAST', 'PREMIUM STEAK AND EGGS BREAKFAST', 'PLATE', '', 'BR-RICHWELL', '', '', 598, 1495, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b75fa8e7199a' OR LOWER(TRIM(item_name)) = LOWER('PREMIUM STEAK AND EGGS BREAKFAST'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-62fb38e301c0', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'CLASSIC CONTINENTAL BREAKFAST', 'CLASSIC CONTINENTAL BREAKFAST', 'PLATE', '', 'BR-RICHWELL', '', '', 278, 695, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-62fb38e301c0' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC CONTINENTAL BREAKFAST'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-a698dab687e0', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'MEDITERRANEAN CONTINENTAL BREAKFAST', 'MEDITERRANEAN CONTINENTAL BREAKFAST', 'PLATE', '', 'BR-RICHWELL', '', '', 358, 895, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-a698dab687e0' OR LOWER(TRIM(item_name)) = LOWER('MEDITERRANEAN CONTINENTAL BREAKFAST'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-38dfa3d65066', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'PARISIAN PASTRY BREAKFAST', 'PARISIAN PASTRY BREAKFAST', 'PLATE', '', 'BR-RICHWELL', '', '', 318, 795, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-38dfa3d65066' OR LOWER(TRIM(item_name)) = LOWER('PARISIAN PASTRY BREAKFAST'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-596869df84e3', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'SWISS BIRCHER MUESLI BREAKFAST', 'SWISS BIRCHER MUESLI BREAKFAST', 'BOWL', '', 'BR-RICHWELL', '', '', 258, 645, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-596869df84e3' OR LOWER(TRIM(item_name)) = LOWER('SWISS BIRCHER MUESLI BREAKFAST'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-bc4a498b2525', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'CLASSIC CHICKEN TOCINO BREAKFAST', 'CLASSIC CHICKEN TOCINO BREAKFAST', 'PLATE', '', 'BR-RICHWELL', '', '', 278, 695, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-bc4a498b2525' OR LOWER(TRIM(item_name)) = LOWER('CLASSIC CHICKEN TOCINO BREAKFAST'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-dfbbf2df5126', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'CRISPY BONELESS BANGUS BREAKFAST', 'CRISPY BONELESS BANGUS BREAKFAST', 'PLATE', '', 'BR-RICHWELL', '', '', 318, 795, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-dfbbf2df5126' OR LOWER(TRIM(item_name)) = LOWER('CRISPY BONELESS BANGUS BREAKFAST'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-b946a1b26867', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'PORK LONGGANISA BREAKFAST', 'PORK LONGGANISA BREAKFAST', 'PLATE', '', 'BR-RICHWELL', '', '', 298, 745, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b946a1b26867' OR LOWER(TRIM(item_name)) = LOWER('PORK LONGGANISA BREAKFAST'));
INSERT INTO tbl_inventory_products_masterlist
    (product_id, category_code, unit_code, inventory_type, item_category, subcategory_item_category, item_name, item_description, unit_of_measure, item_color, item_brand, item_variant, item_size, unit_cost, selling_price, vatable, bar_code, sku, isDiscountable, status, beginning_inventory, actual_count, remaining_count, variance, safety_stock, reordering_point)
SELECT 'BD-2241b4f67550', 'Richwell', 'BU-24cae516f663', 'ALL', 'BREAKFAST', NULL, 'PREMIUM ANGUS BEEF TAPA SILOG', 'PREMIUM ANGUS BEEF TAPA SILOG', 'PLATE', '', 'BR-RICHWELL', '', '', 358, 895, 'Yes', '', '', 'Yes', 'Active', 0, 0, 0, '0', 0, 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-2241b4f67550' OR LOWER(TRIM(item_name)) = LOWER('PREMIUM ANGUS BEEF TAPA SILOG'));

-- Prices per sales type (pricing code)
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-2d8f9ee407bb', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-2d8f9ee407bb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-2d8f9ee407bb' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-2d8f9ee407bb', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-2d8f9ee407bb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-2d8f9ee407bb' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-2d8f9ee407bb', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-2d8f9ee407bb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-2d8f9ee407bb' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-2d8f9ee407bb', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-2d8f9ee407bb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-2d8f9ee407bb' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-2d8f9ee407bb', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-2d8f9ee407bb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-2d8f9ee407bb' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-2d8f9ee407bb', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-2d8f9ee407bb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-2d8f9ee407bb' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-c6a0f136c90f', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c6a0f136c90f')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c6a0f136c90f' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-c6a0f136c90f', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c6a0f136c90f')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c6a0f136c90f' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-c6a0f136c90f', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c6a0f136c90f')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c6a0f136c90f' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-c6a0f136c90f', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c6a0f136c90f')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c6a0f136c90f' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-c6a0f136c90f', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c6a0f136c90f')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c6a0f136c90f' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-c6a0f136c90f', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c6a0f136c90f')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c6a0f136c90f' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-c2b470d1f0e4', 460, 1150, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c2b470d1f0e4')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c2b470d1f0e4' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-c2b470d1f0e4', 460, 1150, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c2b470d1f0e4')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c2b470d1f0e4' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-c2b470d1f0e4', 460, 1150, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c2b470d1f0e4')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c2b470d1f0e4' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-c2b470d1f0e4', 460, 1150, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c2b470d1f0e4')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c2b470d1f0e4' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-c2b470d1f0e4', 460, 1150, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c2b470d1f0e4')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c2b470d1f0e4' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-c2b470d1f0e4', 460, 1150, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c2b470d1f0e4')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c2b470d1f0e4' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-ef821127bbc0', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-ef821127bbc0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-ef821127bbc0' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-ef821127bbc0', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-ef821127bbc0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-ef821127bbc0' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-ef821127bbc0', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-ef821127bbc0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-ef821127bbc0' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-ef821127bbc0', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-ef821127bbc0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-ef821127bbc0' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-ef821127bbc0', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-ef821127bbc0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-ef821127bbc0' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-ef821127bbc0', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-ef821127bbc0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-ef821127bbc0' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-749a09e330e4', 218, 545, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-749a09e330e4')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-749a09e330e4' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-749a09e330e4', 218, 545, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-749a09e330e4')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-749a09e330e4' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-749a09e330e4', 218, 545, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-749a09e330e4')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-749a09e330e4' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-5b76331e423e', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-5b76331e423e')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-5b76331e423e' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-5b76331e423e', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-5b76331e423e')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-5b76331e423e' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-5b76331e423e', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-5b76331e423e')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-5b76331e423e' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-0afa97e41829', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-0afa97e41829')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-0afa97e41829' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-0afa97e41829', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-0afa97e41829')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-0afa97e41829' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-0afa97e41829', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-0afa97e41829')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-0afa97e41829' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-07dd03cfc1f8', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-07dd03cfc1f8')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-07dd03cfc1f8' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-07dd03cfc1f8', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-07dd03cfc1f8')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-07dd03cfc1f8' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-07dd03cfc1f8', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-07dd03cfc1f8')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-07dd03cfc1f8' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-07645f614591', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-07645f614591')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-07645f614591' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-07645f614591', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-07645f614591')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-07645f614591' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-07645f614591', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-07645f614591')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-07645f614591' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-edc34b442dde', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-edc34b442dde')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-edc34b442dde' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-edc34b442dde', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-edc34b442dde')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-edc34b442dde' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-edc34b442dde', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-edc34b442dde')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-edc34b442dde' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-61ce653d605a', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-61ce653d605a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-61ce653d605a' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-61ce653d605a', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-61ce653d605a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-61ce653d605a' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-61ce653d605a', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-61ce653d605a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-61ce653d605a' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-105e1eb51d9b', 398, 995, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-105e1eb51d9b')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-105e1eb51d9b' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-105e1eb51d9b', 398, 995, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-105e1eb51d9b')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-105e1eb51d9b' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-105e1eb51d9b', 398, 995, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-105e1eb51d9b')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-105e1eb51d9b' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-d2d56a84dc27', 478, 1195, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-d2d56a84dc27')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-d2d56a84dc27' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-d2d56a84dc27', 478, 1195, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-d2d56a84dc27')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-d2d56a84dc27' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-d2d56a84dc27', 478, 1195, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-d2d56a84dc27')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-d2d56a84dc27' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-575cea9380bb', 998, 2495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-575cea9380bb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-575cea9380bb' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-575cea9380bb', 998, 2495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-575cea9380bb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-575cea9380bb' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-575cea9380bb', 998, 2495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-575cea9380bb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-575cea9380bb' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-ae07fc484df5', 918, 2295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-ae07fc484df5')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-ae07fc484df5' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-ae07fc484df5', 918, 2295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-ae07fc484df5')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-ae07fc484df5' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-ae07fc484df5', 918, 2295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-ae07fc484df5')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-ae07fc484df5' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-5317c64e3861', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-5317c64e3861')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-5317c64e3861' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-5317c64e3861', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-5317c64e3861')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-5317c64e3861' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-5317c64e3861', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-5317c64e3861')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-5317c64e3861' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-e6a674891601', 210, 525, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e6a674891601')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-e6a674891601' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-e6a674891601', 210, 525, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e6a674891601')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-e6a674891601' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-e6a674891601', 210, 525, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e6a674891601')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-e6a674891601' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-e6a674891601', 210, 525, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e6a674891601')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-e6a674891601' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-e6a674891601', 210, 525, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e6a674891601')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-e6a674891601' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-9d1cf806dd06', 198, 495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d1cf806dd06')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9d1cf806dd06' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-9d1cf806dd06', 198, 495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d1cf806dd06')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9d1cf806dd06' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-9d1cf806dd06', 198, 495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d1cf806dd06')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9d1cf806dd06' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-9d1cf806dd06', 198, 495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d1cf806dd06')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9d1cf806dd06' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-9d1cf806dd06', 198, 495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d1cf806dd06')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9d1cf806dd06' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-e3e4e1938df6', 190, 475, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e3e4e1938df6')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-e3e4e1938df6' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-e3e4e1938df6', 190, 475, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e3e4e1938df6')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-e3e4e1938df6' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-e3e4e1938df6', 190, 475, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e3e4e1938df6')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-e3e4e1938df6' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-e3e4e1938df6', 190, 475, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e3e4e1938df6')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-e3e4e1938df6' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-e3e4e1938df6', 190, 475, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-e3e4e1938df6')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-e3e4e1938df6' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-77fef7791506', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-77fef7791506')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-77fef7791506' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-77fef7791506', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-77fef7791506')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-77fef7791506' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-77fef7791506', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-77fef7791506')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-77fef7791506' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-77fef7791506', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-77fef7791506')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-77fef7791506' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-77fef7791506', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-77fef7791506')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-77fef7791506' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-6d443882edeb', 1700, 4250, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6d443882edeb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6d443882edeb' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-6d443882edeb', 1700, 4250, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6d443882edeb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6d443882edeb' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-6d443882edeb', 1700, 4250, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6d443882edeb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6d443882edeb' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-6d443882edeb', 1700, 4250, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6d443882edeb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6d443882edeb' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-6d443882edeb', 1700, 4250, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6d443882edeb')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6d443882edeb' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-b057b59b1122', 1980, 4950, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b057b59b1122')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b057b59b1122' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-b057b59b1122', 1980, 4950, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b057b59b1122')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b057b59b1122' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-b057b59b1122', 1980, 4950, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b057b59b1122')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b057b59b1122' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-b057b59b1122', 1980, 4950, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b057b59b1122')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b057b59b1122' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-b057b59b1122', 1980, 4950, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b057b59b1122')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b057b59b1122' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-f129fc23f79f', 1860, 4650, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-f129fc23f79f')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-f129fc23f79f' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-f129fc23f79f', 1860, 4650, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-f129fc23f79f')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-f129fc23f79f' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-f129fc23f79f', 1860, 4650, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-f129fc23f79f')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-f129fc23f79f' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-f129fc23f79f', 1860, 4650, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-f129fc23f79f')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-f129fc23f79f' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-f129fc23f79f', 1860, 4650, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-f129fc23f79f')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-f129fc23f79f' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-39c27b4035cd', 2100, 5250, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-39c27b4035cd')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-39c27b4035cd' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-39c27b4035cd', 2100, 5250, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-39c27b4035cd')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-39c27b4035cd' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-39c27b4035cd', 2100, 5250, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-39c27b4035cd')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-39c27b4035cd' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-39c27b4035cd', 2100, 5250, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-39c27b4035cd')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-39c27b4035cd' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-39c27b4035cd', 2100, 5250, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-39c27b4035cd')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-39c27b4035cd' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-a882345ebcd0', 110, 275, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-a882345ebcd0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-a882345ebcd0' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-a882345ebcd0', 110, 275, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-a882345ebcd0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-a882345ebcd0' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-a882345ebcd0', 110, 275, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-a882345ebcd0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-a882345ebcd0' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-a882345ebcd0', 110, 275, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-a882345ebcd0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-a882345ebcd0' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-a882345ebcd0', 110, 275, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-a882345ebcd0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-a882345ebcd0' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-a882345ebcd0', 110, 275, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-a882345ebcd0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-a882345ebcd0' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-c5f3cbb96cfe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c5f3cbb96cfe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c5f3cbb96cfe' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-c5f3cbb96cfe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c5f3cbb96cfe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c5f3cbb96cfe' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-c5f3cbb96cfe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c5f3cbb96cfe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c5f3cbb96cfe' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-c5f3cbb96cfe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c5f3cbb96cfe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c5f3cbb96cfe' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-c5f3cbb96cfe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c5f3cbb96cfe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c5f3cbb96cfe' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-c5f3cbb96cfe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c5f3cbb96cfe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c5f3cbb96cfe' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-505b703e0efe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-505b703e0efe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-505b703e0efe' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-505b703e0efe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-505b703e0efe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-505b703e0efe' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-505b703e0efe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-505b703e0efe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-505b703e0efe' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-505b703e0efe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-505b703e0efe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-505b703e0efe' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-505b703e0efe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-505b703e0efe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-505b703e0efe' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-505b703e0efe', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-505b703e0efe')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-505b703e0efe' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-369fa7f39a17', 130, 325, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-369fa7f39a17')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-369fa7f39a17' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-369fa7f39a17', 130, 325, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-369fa7f39a17')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-369fa7f39a17' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-369fa7f39a17', 130, 325, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-369fa7f39a17')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-369fa7f39a17' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-369fa7f39a17', 130, 325, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-369fa7f39a17')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-369fa7f39a17' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-369fa7f39a17', 130, 325, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-369fa7f39a17')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-369fa7f39a17' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-369fa7f39a17', 130, 325, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-369fa7f39a17')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-369fa7f39a17' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-29d7fb5b3ea0', 198, 495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-29d7fb5b3ea0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-29d7fb5b3ea0' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-29d7fb5b3ea0', 198, 495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-29d7fb5b3ea0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-29d7fb5b3ea0' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-29d7fb5b3ea0', 198, 495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-29d7fb5b3ea0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-29d7fb5b3ea0' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-29d7fb5b3ea0', 198, 495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-29d7fb5b3ea0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-29d7fb5b3ea0' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-29d7fb5b3ea0', 198, 495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-29d7fb5b3ea0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-29d7fb5b3ea0' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-6ef03a6f1038', 190, 475, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6ef03a6f1038')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6ef03a6f1038' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-6ef03a6f1038', 190, 475, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6ef03a6f1038')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6ef03a6f1038' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-6ef03a6f1038', 190, 475, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6ef03a6f1038')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6ef03a6f1038' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-6ef03a6f1038', 190, 475, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6ef03a6f1038')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6ef03a6f1038' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-6ef03a6f1038', 190, 475, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6ef03a6f1038')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6ef03a6f1038' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-1d4c5d553a1a', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-1d4c5d553a1a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-1d4c5d553a1a' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-1d4c5d553a1a', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-1d4c5d553a1a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-1d4c5d553a1a' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-1d4c5d553a1a', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-1d4c5d553a1a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-1d4c5d553a1a' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-1d4c5d553a1a', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-1d4c5d553a1a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-1d4c5d553a1a' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-1d4c5d553a1a', 238, 595, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-1d4c5d553a1a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-1d4c5d553a1a' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-9d043eb35b39', 218, 545, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d043eb35b39')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9d043eb35b39' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-9d043eb35b39', 218, 545, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d043eb35b39')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9d043eb35b39' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-9d043eb35b39', 218, 545, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d043eb35b39')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9d043eb35b39' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-9d043eb35b39', 218, 545, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d043eb35b39')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9d043eb35b39' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-9d043eb35b39', 218, 545, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9d043eb35b39')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9d043eb35b39' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-0e57c35edced', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-0e57c35edced')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-0e57c35edced' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-0e57c35edced', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-0e57c35edced')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-0e57c35edced' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-0e57c35edced', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-0e57c35edced')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-0e57c35edced' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-0e57c35edced', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-0e57c35edced')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-0e57c35edced' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-0e57c35edced', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-0e57c35edced')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-0e57c35edced' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-0e57c35edced', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-0e57c35edced')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-0e57c35edced' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-c739d1c3d0a9', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c739d1c3d0a9')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c739d1c3d0a9' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-c739d1c3d0a9', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c739d1c3d0a9')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c739d1c3d0a9' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-c739d1c3d0a9', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c739d1c3d0a9')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c739d1c3d0a9' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-c739d1c3d0a9', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c739d1c3d0a9')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c739d1c3d0a9' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-c739d1c3d0a9', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-c739d1c3d0a9')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-c739d1c3d0a9' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-3ce4507ffb95', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ce4507ffb95')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ce4507ffb95' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-3ce4507ffb95', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ce4507ffb95')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ce4507ffb95' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-3ce4507ffb95', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ce4507ffb95')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ce4507ffb95' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-3ce4507ffb95', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ce4507ffb95')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ce4507ffb95' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-3ce4507ffb95', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ce4507ffb95')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ce4507ffb95' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-3ce4507ffb95', 66, 165, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ce4507ffb95')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ce4507ffb95' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-9dcd4c2b82ab', 106, 265, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9dcd4c2b82ab')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9dcd4c2b82ab' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-9dcd4c2b82ab', 106, 265, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9dcd4c2b82ab')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9dcd4c2b82ab' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-9dcd4c2b82ab', 106, 265, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9dcd4c2b82ab')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9dcd4c2b82ab' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-9dcd4c2b82ab', 106, 265, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9dcd4c2b82ab')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9dcd4c2b82ab' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-9dcd4c2b82ab', 106, 265, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9dcd4c2b82ab')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9dcd4c2b82ab' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-9dcd4c2b82ab', 106, 265, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-9dcd4c2b82ab')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-9dcd4c2b82ab' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-50005858e1bc', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-50005858e1bc')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-50005858e1bc' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-50005858e1bc', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-50005858e1bc')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-50005858e1bc' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-50005858e1bc', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-50005858e1bc')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-50005858e1bc' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-50005858e1bc', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-50005858e1bc')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-50005858e1bc' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-50005858e1bc', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-50005858e1bc')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-50005858e1bc' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-50005858e1bc', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-50005858e1bc')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-50005858e1bc' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-7870a0e68519', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-7870a0e68519')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-7870a0e68519' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-7870a0e68519', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-7870a0e68519')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-7870a0e68519' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-7870a0e68519', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-7870a0e68519')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-7870a0e68519' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-7870a0e68519', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-7870a0e68519')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-7870a0e68519' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-7870a0e68519', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-7870a0e68519')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-7870a0e68519' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-7870a0e68519', 118, 295, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-7870a0e68519')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-7870a0e68519' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-3ffda64d1f5a', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ffda64d1f5a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ffda64d1f5a' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-3ffda64d1f5a', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ffda64d1f5a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ffda64d1f5a' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-3ffda64d1f5a', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ffda64d1f5a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ffda64d1f5a' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-3ffda64d1f5a', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ffda64d1f5a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ffda64d1f5a' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-3ffda64d1f5a', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ffda64d1f5a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ffda64d1f5a' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-3ffda64d1f5a', 98, 245, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-3ffda64d1f5a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-3ffda64d1f5a' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-6affa056528a', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6affa056528a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6affa056528a' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-6affa056528a', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6affa056528a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6affa056528a' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-6affa056528a', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-6affa056528a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-6affa056528a' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-25551e034113', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-25551e034113')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-25551e034113' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-25551e034113', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-25551e034113')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-25551e034113' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-25551e034113', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-25551e034113')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-25551e034113' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-b5db28dddb8c', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b5db28dddb8c')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b5db28dddb8c' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-b5db28dddb8c', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b5db28dddb8c')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b5db28dddb8c' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-b5db28dddb8c', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b5db28dddb8c')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b5db28dddb8c' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-b75fa8e7199a', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b75fa8e7199a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b75fa8e7199a' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-b75fa8e7199a', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b75fa8e7199a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b75fa8e7199a' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-b75fa8e7199a', 598, 1495, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b75fa8e7199a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b75fa8e7199a' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-62fb38e301c0', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-62fb38e301c0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-62fb38e301c0' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-62fb38e301c0', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-62fb38e301c0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-62fb38e301c0' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-62fb38e301c0', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-62fb38e301c0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-62fb38e301c0' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-a698dab687e0', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-a698dab687e0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-a698dab687e0' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-a698dab687e0', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-a698dab687e0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-a698dab687e0' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-a698dab687e0', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-a698dab687e0')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-a698dab687e0' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-38dfa3d65066', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-38dfa3d65066')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-38dfa3d65066' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-38dfa3d65066', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-38dfa3d65066')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-38dfa3d65066' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-38dfa3d65066', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-38dfa3d65066')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-38dfa3d65066' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-596869df84e3', 258, 645, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-596869df84e3')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-596869df84e3' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-596869df84e3', 258, 645, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-596869df84e3')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-596869df84e3' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-596869df84e3', 258, 645, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-596869df84e3')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-596869df84e3' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-bc4a498b2525', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-bc4a498b2525')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-bc4a498b2525' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-bc4a498b2525', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-bc4a498b2525')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-bc4a498b2525' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-bc4a498b2525', 278, 695, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-bc4a498b2525')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-bc4a498b2525' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-dfbbf2df5126', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-dfbbf2df5126')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-dfbbf2df5126' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-dfbbf2df5126', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-dfbbf2df5126')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-dfbbf2df5126' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-dfbbf2df5126', 318, 795, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-dfbbf2df5126')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-dfbbf2df5126' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-b946a1b26867', 298, 745, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b946a1b26867')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b946a1b26867' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-b946a1b26867', 298, 745, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b946a1b26867')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b946a1b26867' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-b946a1b26867', 298, 745, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-b946a1b26867')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-b946a1b26867' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-2241b4f67550', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-2241b4f67550')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-2241b4f67550' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-2241b4f67550', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-2241b4f67550')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-2241b4f67550' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-941c2348fadc', 'BD-2241b4f67550', 358, 895, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-2241b4f67550')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-2241b4f67550' AND pricing_code = 'PC-941c2348fadc' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-3a153bfe284e', 'BD-319cdbbd892a', 130, 325, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-319cdbbd892a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-319cdbbd892a' AND pricing_code = 'PC-3a153bfe284e' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-44227a409905', 'BD-319cdbbd892a', 130, 325, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-319cdbbd892a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-319cdbbd892a' AND pricing_code = 'PC-44227a409905' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-70e65eb31edf', 'BD-319cdbbd892a', 130, 325, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-319cdbbd892a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-319cdbbd892a' AND pricing_code = 'PC-70e65eb31edf' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-7ac4a37e4fe5', 'BD-319cdbbd892a', 130, 325, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-319cdbbd892a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-319cdbbd892a' AND pricing_code = 'PC-7ac4a37e4fe5' AND deletestatus = 'Active');
INSERT INTO tbl_pricing_details (pricing_code, inv_code, cost_per_uom, srp, deletestatus, usertracker, createdtime)
SELECT 'PC-cc075e7fc19d', 'BD-319cdbbd892a', 130, 325, 'Active', '2026111101462844', NOW()
FROM DUAL WHERE EXISTS (SELECT 1 FROM tbl_inventory_products_masterlist WHERE product_id = 'BD-319cdbbd892a')
  AND NOT EXISTS (SELECT 1 FROM tbl_pricing_details WHERE inv_code = 'BD-319cdbbd892a' AND pricing_code = 'PC-cc075e7fc19d' AND deletestatus = 'Active');

-- CORONA EXTRA: menu price PHP 325
UPDATE tbl_inventory_products_masterlist SET selling_price = 325, unit_cost = 130 WHERE item_name = 'CORONA EXTRA';
UPDATE tbl_pricing_details p JOIN tbl_inventory_products_masterlist m ON m.product_id = p.inv_code
   SET p.srp = 325, p.cost_per_uom = 130
 WHERE m.item_name = 'CORONA EXTRA' AND p.deletestatus = 'Active';

COMMIT;
