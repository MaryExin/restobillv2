import useZustandLayoutMode from "../context/useZustandLayoutMode";
import useZustandSecondScreen from "../context/useZustandSecondScreen";

/**
 * Whether the customer display (2nd screen) is on for this PC, in any layout
 * mode. Until the switch is used on this PC, Kiosk keeps its previous
 * behavior (on) and the other layouts stay off.
 */
export default function useSecondScreenEnabled() {
  const { layoutMode } = useZustandLayoutMode();
  const secondScreenSetting = useZustandSecondScreen(
    (state) => state.secondScreenSetting,
  );

  return secondScreenSetting === null
    ? layoutMode === "Kiosk"
    : secondScreenSetting;
}
