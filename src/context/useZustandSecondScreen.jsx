import create from "zustand";

// Customer display (2nd screen) on/off, saved per PC because only some
// terminals have a second monitor. null = never set on this PC.
const STORAGE_KEY = "pos-second-screen-enabled";

const readSetting = () => {
  try {
    const value = localStorage.getItem(STORAGE_KEY);
    return value === null ? null : value === "true";
  } catch {
    return null;
  }
};

const useZustandSecondScreen = create((set) => ({
  secondScreenSetting: readSetting(),

  setSecondScreenEnabled: (enabled) => {
    const value = Boolean(enabled);
    try {
      localStorage.setItem(STORAGE_KEY, String(value));
    } catch {
      // Storage unavailable: keep the choice for this session only.
    }
    set({ secondScreenSetting: value });
  },
}));

export default useZustandSecondScreen;
