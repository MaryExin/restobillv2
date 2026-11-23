import { useEffect } from "react";
import useSecondScreenEnabled from "./useSecondScreenEnabled";

/**
 * Manages the customer-facing second monitor window (any layout mode).
 * - Opens a dedicated BrowserWindow on the secondary display when the
 *   "Customer Display (2nd Screen)" setting is on.
 * - Closes it automatically when the setting is turned off.
 * - No-ops gracefully in browser / non-Electron environments.
 */
export function useKioskSecondScreen() {
  const secondScreenEnabled = useSecondScreenEnabled();

  useEffect(() => {
    if (!window.kioskAPI) return;

    if (!secondScreenEnabled) {
      window.kioskAPI.closeSecondScreen().catch(() => {});
      return;
    }

    window.kioskAPI
      .getScreens()
      .then(({ hasSecondary }) => {
        if (hasSecondary) {
          window.kioskAPI.openSecondScreen().catch(console.error);
        }
      })
      .catch(console.error);
  }, [secondScreenEnabled]);
}
