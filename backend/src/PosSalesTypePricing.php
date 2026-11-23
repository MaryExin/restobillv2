<?php
declare(strict_types=1);

/** Resolve the sales-type identity through the selected unit's mapping. */
function posFindSalesTypePricing(PDO $pdo, string $unitCode, string $description): ?array
{
    $statement = $pdo->prepare("SELECT mapping.sales_type_id, mapping.pricing_category
        FROM tbl_pricing_by_sales_type mapping
        INNER JOIN lkp_sales_type sales ON sales.sales_type_id=mapping.sales_type_id
        WHERE mapping.busunitcode=? AND sales.description=?
          AND UPPER(TRIM(mapping.deletestatus))='ACTIVE'
          AND UPPER(TRIM(sales.deletestatus))='ACTIVE'
        ORDER BY mapping.seq LIMIT 2");
    $statement->execute([$unitCode, $description]);
    $matches = $statement->fetchAll(PDO::FETCH_ASSOC);
    if (count($matches) > 1) throw new RuntimeException('Multiple active pricing mappings exist for this sales type and business unit. Resolve the duplicate mappings before ordering.', 409);
    return $matches[0] ?? null;
}
