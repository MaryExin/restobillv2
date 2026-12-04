import { getOrderItemDisplayName } from "./orderItemDisplayName.mjs";

const tidy = (value) => String(value ?? "").trim().replace(/\s+/gu, " ");
const upper = (value) => tidy(value).toUpperCase();
const instructionFor = (item) => String(item?.itemInstruction || item?.item_instruction || "").replace(/\r\n?/gu, "\n");
const codeFor = (item) => {
  const code = item?.product_id ?? item?.code ?? item?.sku;
  return typeof code === "string" || (typeof code === "number" && Number.isFinite(code)) ? tidy(code) : "";
};
const categoryFor = (item) => upper(item?.item_category).replace(/\s+(?:HALF|WHOLE)$/u, "").trim();
const rawName = (item) => tidy(item?.name ?? item?.item_name).replace(/[“”″]/gu, '"');
const displayName = (item, fallback = "-") => getOrderItemDisplayName(typeof item === "string" ? item
  : [item?.name, item?.item_name, item?.originalName, item?.product_id, item?.code, item?.sku]
    .find((value) => (typeof value === "string" || typeof value === "number") && tidy(value)) ?? fallback);
const finiteNonnegative = (value) => Number.isFinite(value) && value >= 0;
const sum = (rows, key) => rows.reduce((total, row) => total + row[key], 0);
const moneySum = (rows, key) => Math.round((sum(rows, key) + Number.EPSILON) * 100) / 100;

// Keep common menu abbreviations while matching the sample's readable flavor case.
const flavorCase = (value) => tidy(value).toLowerCase().replace(/\b\p{L}/gu, (char) => char.toUpperCase())
  .replace(/\b(?:Gj|Bbq|Blt)\b/gu, (word) => word.toUpperCase());

function parseHeader(instruction) {
  const [header, ...notes] = instruction.split("\n");
  let match = header.match(/^2-flavor pizza (\d+(?:\.\d+)?)": (.+)$/iu);
  if (match && Number(match[1]) > 0) return {
    kind: "pizza", size: Number(match[1]), prefix: `2-flavor pizza ${match[1]}": `,
    name: `2 FLVRS ${match[1]}"`, header, instruction: notes.join("\n"),
  };
  match = header.match(/^2-flavor chicken (Solo|Double|Group): (.+)$/iu);
  if (match) return {
    kind: "chicken", size: upper(match[1]), prefix: `2-flavor chicken ${match[1]}: `,
    name: `2 FLVRS ${upper(match[1])}`, header, instruction: notes.join("\n"),
  };
  if (/^2-flavor chicken wings platter: .+$/iu.test(header)) return {
    kind: "platter", prefix: "2-flavor chicken wings platter: ",
    name: "2 FLVRS WHOLE PLATTER", header, instruction: notes.join("\n"),
  };
  return null;
}

function flavorDetails(item, header) {
  if (item?._isPizzaCombination || item?._isChickenCombination || item?._isCoffeeAddon
    || item?._isFolder || item?._isVariantGroup) return null;
  const name = rawName(item);
  const category = categoryFor(item);
  if (header.kind === "pizza") {
    if (category && !/\bPIZZA\b/u.test(category)) return null;
    const match = name.match(/^(.+?)\s+HALF\s+(\d+(?:\.\d+)?)\s*(?:"|in(?:ch(?:es)?)?\.?)$/iu)
      || name.match(/^(.+?)\s+(\d+(?:\.\d+)?)\s*(?:"|in(?:ch(?:es)?)?\.?)\s+HALF$/iu);
    return match && Number(match[2]) === header.size ? { flavor: tidy(match[1]), category } : null;
  }
  if (header.kind === "platter") {
    if (category && category !== "CHICKEN WINGS PLATTER") return null;
    const match = name.match(/^(.+)\s+HALF$/iu);
    if (!match || /\b(?:BUFFALO|BUFALLO)\s+WINGS\b|\b(?:SOLO|DOUBLE|GROUP|WHOLE)\b|\d\s*"/iu.test(match[1])) return null;
    return { flavor: tidy(match[1]), category };
  }
  const wings = name.match(/^(?:BUFFALO|BUFALLO) WINGS (SOLO|DOUBLE|GROUP)(?: (SPICY))? HALF$/iu);
  if (wings && upper(wings[1]) === header.size
    && (!category || ["BUFFALO WINGS", "BUFALLO WINGS"].includes(category))) {
    return { flavor: `BUFFALO WINGS ${wings[2] ? "Spicy" : "Original"}`, category };
  }
  const chicken = name.match(/^GJ FRIED CHICKEN (SOLO|DOUBLE|GROUP) HALF$/iu);
  return chicken && upper(chicken[1]) === header.size && (!category || category === "GJ FRIED CHICKEN")
    ? { flavor: "GJ FRIED CHICKEN", category } : null;
}

// A pair with different tax/discount/status attributes must keep its original
// financial lines. Never pair items across a transaction or loaded/new boundary.
function boundary(item) {
  const fields = ["transaction_id", "order_status", "status", "unit_of_measure", "vatable",
    "isDiscountable", "is_discountable", "discount_type", "discount_rate", "discount_percentage",
    "vat_rate", "void_id", "refund_id", "void_date", "refund_date"];
  return [Boolean(item?.isLoadedFromDB), ...fields.map((key) => upper(item?.[key]))];
}

function groupSize(value, groupName = "") {
  if (typeof value !== "string" || /[\r\n\u0000-\u001f\u007f]/u.test(value)) return null;
  const size = upper(value).replace(/[“”″]/gu, '"');
  const inches = size.match(/^(\d+(?:\.\d+)?)\s*(?:"|IN(?:CH(?:ES)?)?\.?)$/u);
  if (inches) return Number(inches[1]) > 0 ? `${inches[1]}"` : null;
  if (/^\d+(?:\.\d+)?$/u.test(size)) {
    if (!(Number(size) > 0)) return null;
    return /\bPIZZA\b/u.test(upper(groupName)) ? `${size}"` : size;
  }
  return /^[\p{L}\p{N}][\p{L}\p{N} ."'()+/-]{0,63}$/u.test(size) ? size : null;
}

function snapshotPart(row) {
  const selection = row.source?.group_selection;
  if (!selection || typeof selection !== "object" || Array.isArray(selection)
    || selection.portion !== "half_and_half" || ![0, 1].includes(selection.part_index)
    || !Array.isArray(selection.variants) || selection.variants.length !== 2
    || !selection.variants.every((code) => typeof code === "string" && tidy(code))
    || selection.variants[0] === selection.variants[1]
    || !Array.isArray(selection.variant_names) || selection.variant_names.length !== 2
    || !selection.variant_names.every((name) => typeof name === "string" && tidy(name))
    || upper(selection.variant_names[0]) === upper(selection.variant_names[1])) return null;
  const size = groupSize(selection.size, selection.group_name);
  const count = Number(selection.unit_count);
  if (!size || !Number.isInteger(count) || count < 1 || count > 10000
    || codeFor(row.source) !== selection.variants[selection.part_index]
    || row.quantity !== count / 2 || !finiteNonnegative(row.unitPrice)
    || !finiteNonnegative(row.amount)) return null;
  // Canonical snapshots differ only in their part number and recipe. Compare
  // every shared field, including optional saved price and size-option metadata.
  const shared = Object.fromEntries(Object.entries(selection)
    .filter(([key]) => key !== "part_index" && key !== "recipe_snapshot"));
  let signature;
  try {
    signature = JSON.stringify(shared, (_key, value) => value && typeof value === "object" && !Array.isArray(value)
      ? Object.fromEntries(Object.keys(value).sort().map((key) => [key, value[key]])) : value);
  } catch {
    return null;
  }
  return { selection, signature, size };
}

function snapshotCombination(parts) {
  if (parts.length !== 2) return null;
  const first = snapshotPart(parts[0]);
  const second = snapshotPart(parts[1]);
  if (!first || !second || first.selection.part_index === second.selection.part_index
    || first.signature !== second.signature || parts[0].instruction !== parts[1].instruction
    || JSON.stringify(boundary(parts[0].source)) !== JSON.stringify(boundary(parts[1].source))) return null;
  const quantity = sum(parts, "quantity");
  const amount = moneySum(parts, "amount");
  const unitPrice = amount / quantity;
  if (!finiteNonnegative(amount) || !finiteNonnegative(unitPrice)) return null;
  return {
    source: parts[0].source, sources: parts.map((row) => row.source),
    name: `2 FLVRS ${first.size}`, flavors: first.selection.variant_names.map(flavorCase).join(", "),
    quantity, unitPrice, amount, instruction: parts[0].instruction, combined: true,
  };
}

/**
 * Presentation only. Source objects and original quantities/SKUs stay intact.
 * Renderer callbacks retain its existing line-amount policy (including stored
 * void/refund subtotals). Totals should continue to use the original item array.
 */
export function getOrderPrintRows(items, options = {}) {
  if (!Array.isArray(items)) return [];
  const quantityFor = options.quantity || ((item) => Number(item?.sales_quantity ?? item?.quantity ?? item?.qty ?? 0));
  const priceFor = options.unitPrice || ((item) => Number(item?.selling_price ?? item?.price ?? item?.unit_price ?? NaN));
  const amountFor = options.lineAmount || ((item) => item?.subtotal != null && tidy(item.subtotal) !== ""
    ? Number(item.subtotal) : quantityFor(item) * priceFor(item));
  const rows = items.map((source) => ({
    source, sources: [source], name: displayName(source), flavors: "",
    quantity: quantityFor(source), unitPrice: priceFor(source), amount: amountFor(source),
    instruction: instructionFor(source), combined: false,
  }));
  const candidates = new Map();
  const snapshots = new Map();
  for (const row of rows) {
    if (row.source?.group_selection != null) {
      const id = row.source.group_selection?.selection_id;
      if (typeof id === "string" && /^[A-Za-z0-9_-]{8,64}$/u.test(id)) {
        const key = JSON.stringify([id, row.source.transaction_id, row.source.Category_Code,
          row.source.Unit_Code, Boolean(row.source.isLoadedFromDB)]);
        if (!snapshots.has(key)) snapshots.set(key, []);
        snapshots.get(key).push(row);
      }
      // A partial or malformed explicit selection must never be reinterpreted
      // as legacy HALF-SKU rows, whose quantities follow a different convention.
      continue;
    }
    if (!parseHeader(row.instruction)) continue;
    const key = JSON.stringify([row.instruction, boundary(row.source)]);
    if (!candidates.has(key)) candidates.set(key, []);
    candidates.get(key).push(row);
  }
  const replacements = new Map();
  const hidden = new Set();
  for (const parts of snapshots.values()) {
    const combination = snapshotCombination(parts);
    if (!combination) continue;
    replacements.set(parts[0], combination);
    hidden.add(parts[1]);
  }
  for (const parts of candidates.values()) {
    const header = parseHeader(parts[0].instruction);
    const products = new Map();
    let valid = true;
    for (const row of parts) {
      const code = codeFor(row.source);
      const flavor = flavorDetails(row.source, header);
      if (!code || !flavor || !finiteNonnegative(row.unitPrice) || !(row.quantity > 0)
        || !Number.isFinite(row.quantity) || !finiteNonnegative(row.amount)) { valid = false; break; }
      if (!products.has(code)) products.set(code, { flavor, rows: [] });
      const product = products.get(code);
      if (upper(product.flavor.flavor) !== upper(flavor.flavor)
        || (product.rows.length && product.rows[0].unitPrice !== row.unitPrice)) { valid = false; break; }
      product.rows.push(row);
    }
    if (!valid || products.size !== 2) continue;
    const [first, second] = [...products.values()];
    const quantity = sum(first.rows, "quantity");
    if (quantity !== sum(second.rows, "quantity") || !Number.isFinite(quantity)
      || upper(first.flavor.flavor) === upper(second.flavor.flavor)) continue;
    if (header.kind !== "chicken" && first.flavor.category && second.flavor.category
      && first.flavor.category !== second.flavor.category) continue;
    const flavors = [first.flavor.flavor, second.flavor.flavor];
    if (upper(header.header) !== upper(header.prefix + flavors.join(" + "))) {
      flavors.reverse();
      if (upper(header.header) !== upper(header.prefix + flavors.join(" + "))) continue;
    }
    const unitPrice = first.rows[0].unitPrice + second.rows[0].unitPrice;
    const amount = moneySum(parts, "amount");
    if (!Number.isFinite(unitPrice) || !Number.isFinite(amount)) continue;
    replacements.set(parts[0], {
      source: parts[0].source, sources: parts.map((row) => row.source), name: header.name,
      flavors: flavors.map(flavorCase).join(", "), quantity, unitPrice, amount,
      instruction: header.instruction, combined: true,
    });
    parts.slice(1).forEach((row) => hidden.add(row));
  }
  return rows.filter((row) => !hidden.has(row)).map((row) => replacements.get(row) || row);
}

// Individual QR labels retain their original encoded SKU, price and copy count.
// Their parent order supplies display-only pair labels before expanding copies.
export function getOrderPrintLabel(item) {
  if (typeof item?.printCombinationName === "string" && typeof item?.printCombinationFlavors === "string"
    && item.printCombinationName.startsWith("2 FLVRS ")
    && groupSize(item.printCombinationName.slice(8)) === item.printCombinationName.slice(8)
    && item.printCombinationFlavors.trim()) {
    return { name: item.printCombinationName, flavors: item.printCombinationFlavors };
  }
  return { name: displayName(item, "ITEM"), flavors: "" };
}

export function withOrderPrintLabels(items) {
  if (!Array.isArray(items)) return [];
  const labels = new Map();
  for (const row of getOrderPrintRows(items)) {
    if (row.combined) row.sources.forEach((source) => labels.set(source, {
      printCombinationName: row.name, printCombinationFlavors: row.flavors,
    }));
  }
  return items.map((item) => labels.has(item) ? { ...item, ...labels.get(item) } : item);
}
