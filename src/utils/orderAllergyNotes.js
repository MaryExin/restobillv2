// Allergy declarations must reach every kitchen ticket, including PDF fallbacks.
// Strip device-control bytes before sending customer-entered text to a printer.
export function buildOrderPrintInstructions(instructions, allergyNotes) {
  const allergies = String(allergyNotes ?? "")
    .replace(/[\u0000-\u0008\u000b-\u001f\u007f]/g, "")
    .trim();
  const notes = String(instructions ?? "");
  return allergies ? [`ALLERGY ALERT: ${allergies}`, notes].filter(Boolean).join("\n") : notes;
}

export function hasUnsavedOrderAllergies(allergyNotes, savedAllergyNotes) {
  return String(allergyNotes ?? "").trim() !== String(savedAllergyNotes ?? "").trim();
}
