// Build once after acceptance. Printing/retrying this snapshot never accepts an
// order again, and a pending-queue refresh cannot change the items on the ticket.
export function buildQrAcceptedPrintJob(order, receipt) {
  if (receipt?.status !== "accepted" || !receipt.transaction_id) {
    throw new Error("The order must be accepted into the POS before printing.");
  }
  return {
    order: {
      ...order,
      items: (order.items || []).map((item) => ({ ...item })),
      transaction_allergy_notes: receipt.transaction_allergy_notes,
    },
    transactionId: receipt.transaction_id,
    printMode: receipt.is_additional ? "additional" : "new",
    requiresRebilling: Boolean(receipt.requires_rebilling),
  };
}
