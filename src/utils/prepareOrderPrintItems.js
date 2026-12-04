const text = (value) => typeof value === "string" || typeof value === "number" ? String(value).trim() : "";
const missing = (value) => value == null || (typeof value === "string" && value.trim() === "");
const numericId = (value) => {
  const id = text(value);
  return /^[1-9]\d*$/u.test(id) && Number.isSafeInteger(Number(id)) ? id : null;
};
const numericValue = (value) => !missing(value) && ["number", "string"].includes(typeof value)
  && Number.isFinite(Number(value)) && Number(value) >= 0 ? Number(value) : null;

// If a caller carries both API and cart aliases, they must identify the same
// saved detail. Conflicting aliases cannot be resolved by choosing one silently.
function valueFor(row, keys, normalize = text) {
  const values = keys.filter((key) => !missing(row?.[key])).map((key) => normalize(row[key]));
  return values.length && values.every((value) => value !== null && value !== "" && value === values[0])
    ? values[0] : null;
}

function detailIdentity(item) {
  if (!item || typeof item !== "object" || Array.isArray(item)) return null;
  const id = valueFor(item, ["ID", "id", "databaseID"], numericId);
  const product = valueFor(item, ["product_id", "code"]);
  const quantity = valueFor(item, ["sales_quantity", "quantity", "qty"], numericValue);
  const price = valueFor(item, ["selling_price", "price", "unit_price"], numericValue);
  return id && product && quantity > 0 && price !== null ? { id, product, quantity, price } : null;
}

function completeMetadata(item) {
  const instruction = item?.itemInstruction || item?.item_instruction;
  if (typeof instruction === "string" && /^2-flavor (?:pizza|chicken)\b/iu.test(instruction)) return true;
  const selection = item?.group_selection;
  return Boolean(selection && typeof selection === "object" && !Array.isArray(selection)
    && typeof selection.selection_id === "string" && selection.selection_id
    && typeof selection.size === "string" && selection.size.trim()
    && ["whole", "half", "half_and_half"].includes(selection.portion)
    && Array.isArray(selection.variants) && Array.isArray(selection.variant_names)
    && selection.variants.length === (selection.portion === "half_and_half" ? 2 : 1)
    && selection.variant_names.length === selection.variants.length
    && selection.variants.every((value) => typeof value === "string" && value.trim())
    && selection.variant_names.every((value) => typeof value === "string" && value.trim())
    && Number.isInteger(Number(selection.unit_count)) && Number(selection.unit_count) > 0
    && Number.isInteger(selection.part_index) && selection.part_index >= 0
    && selection.part_index < selection.variants.length);
}

function candidatesFor(items) {
  if (!Array.isArray(items) || !items.length) return null;
  const candidates = [];
  const ids = new Set();
  for (const item of items) {
    const identity = detailIdentity(item);
    if (identity) {
      if (ids.has(identity.id)) return null;
      ids.add(identity.id);
    }
    if (completeMetadata(item)) continue;
    if (!identity) return null;
    candidates.push({ item, identity });
  }
  return candidates.length ? candidates : null;
}

function scopesMatch(detail, ...sources) {
  for (const keys of [["Category_Code", "category_code"], ["Unit_Code", "unit_code"]]) {
    const actual = valueFor(detail, keys);
    for (const source of sources) {
      if (!keys.some((key) => !missing(source?.[key]))) continue;
      const expected = valueFor(source, keys);
      if (expected === null || actual === null || actual !== expected) return false;
    }
  }
  return true;
}

/** Merge only verified, missing presentation metadata; never replace saved rows. */
export function mergeOrderPrintItems({ transaction, items, response }) {
  const transactionId = numericId(transaction?.transaction_id);
  const candidates = candidatesFor(items);
  if (!transactionId || !candidates || response?.status === "error" || response?.success === false
    || numericId(response?.summary?.transaction_id) !== transactionId || !Array.isArray(response?.order_details)) return items;
  const details = new Map();
  for (const detail of response.order_details) {
    const id = valueFor(detail, ["ID", "id"], numericId);
    if (!id || details.has(id)) return items;
    details.set(id, detail);
  }
  const verified = [];
  for (const { item, identity } of candidates) {
    const detail = details.get(identity.id);
    const saved = detailIdentity(detail);
    if (!saved || saved.product !== identity.product || saved.quantity !== identity.quantity || saved.price !== identity.price
      || numericId(detail.transaction_id) !== transactionId
      || (!missing(item.transaction_id) && numericId(item.transaction_id) !== transactionId)
      || !scopesMatch(detail, transaction, item, response.summary)) return items;
    verified.push({ item, detail });
  }
  const replacements = new Map();
  for (const { item, detail } of verified) {
    const additions = {};
    if (missing(item.item_instruction) && missing(item.itemInstruction)
      && typeof detail.item_instruction === "string" && detail.item_instruction.trim()) {
      additions.item_instruction = detail.item_instruction;
    }
    if (missing(item.item_category) && typeof detail.item_category === "string" && detail.item_category.trim()) {
      additions.item_category = detail.item_category;
    }
    if (missing(item.group_selection) && completeMetadata({ group_selection: detail.group_selection })) {
      try {
        additions.group_selection = JSON.parse(JSON.stringify(detail.group_selection));
      } catch {
        return items;
      }
    }
    if (Object.keys(additions).length) replacements.set(item, { ...item, ...additions });
  }
  return replacements.size ? items.map((item) => replacements.get(item) || item) : items;
}

/** Existing order reads supply print metadata without changing transaction data. */
export async function prepareOrderPrintItems({ apiHost, transaction, items, fetchImpl = globalThis.fetch }) {
  const transactionId = numericId(transaction?.transaction_id);
  if (!transactionId || !candidatesFor(items) || typeof fetchImpl !== "function" || !text(apiHost)) return items;
  let url;
  try {
    url = new URL(`${text(apiHost).replace(/\/+$/u, "")}/api/view_table_transaction.php`);
    if (!["http:", "https:"].includes(url.protocol)) return items;
    url.searchParams.set("transaction_id", transactionId);
  } catch {
    return items;
  }
  const controller = typeof AbortController === "function" ? new AbortController() : null;
  let timer;
  try {
    const read = (async () => {
      const result = await fetchImpl(url.toString(), {
        method: "GET", cache: "no-store", ...(controller ? { signal: controller.signal } : {}),
      });
      if (!result?.ok) return items;
      return mergeOrderPrintItems({ transaction, items, response: await result.json() });
    })();
    const timeout = new Promise((resolve) => {
      timer = setTimeout(() => { controller?.abort(); resolve(items); }, 5000);
    });
    return await Promise.race([read, timeout]);
  } catch {
    return items;
  } finally {
    clearTimeout(timer);
  }
}
