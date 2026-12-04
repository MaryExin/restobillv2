import test from "node:test";
import assert from "node:assert/strict";
import { buildOrderPrintInstructions, hasUnsavedOrderAllergies } from "../orderAllergyNotes.js";

test("blank and legacy allergy declarations leave existing instructions intact", () => {
  for (const allergy of [undefined, null, "", " \n "]) {
    assert.equal(buildOrderPrintInstructions("Serve together", allergy), "Serve together");
  }
});

test("allergy alerts precede ordinary notes and remove printer-control characters", () => {
  assert.equal(buildOrderPrintInstructions("No ice", " Peanuts\n\x1dShellfish "), "ALLERGY ALERT: Peanuts\nShellfish\nNo ice");
  assert.equal(buildOrderPrintInstructions(null, "Eggs"), "ALLERGY ALERT: Eggs");
});

test("unsaved allergy declarations and explicit clears require saving before reprint", () => {
  assert.equal(hasUnsavedOrderAllergies("Peanuts", ""), true);
  assert.equal(hasUnsavedOrderAllergies("Shellfish", "Peanuts"), true);
  assert.equal(hasUnsavedOrderAllergies("", "Peanuts"), true);
  assert.equal(hasUnsavedOrderAllergies("  Peanuts \n", "Peanuts"), false);
  assert.equal(hasUnsavedOrderAllergies(undefined, null), false);
  const combinedNotes = "Guest allergy declaration\n".repeat(60);
  assert.equal(hasUnsavedOrderAllergies(combinedNotes, combinedNotes), false);
});
