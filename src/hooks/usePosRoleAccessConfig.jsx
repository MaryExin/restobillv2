import { useEffect, useMemo, useState } from "react";
import useApiHost from "./useApiHost";
import useZustandLoginCred from "../context/useZustandLoginCred";
import {
  getActivePosRoleOptions,
  getStoredPosRoleAccessConfig,
  POS_ROLE_ACCESS_CHANGE_EVENT,
} from "../utils/posRoleAccessConfig";
import { hydratePosRoleAccessForHost } from "../utils/posRoleFetch";
import {
  getPosDeveloperSessionExpiry,
  isPosDeveloperSession,
} from "../utils/posRoleAccess";

export { hydratePosRoleAccessForHost };

export const usePosRoleAccessVersion = () => {
  const [version, setVersion] = useState(0);

  useEffect(() => {
    const bump = () => setVersion((value) => value + 1);
    window.addEventListener(POS_ROLE_ACCESS_CHANGE_EVENT, bump);
    window.addEventListener("storage", bump);
    return () => {
      window.removeEventListener(POS_ROLE_ACCESS_CHANGE_EVENT, bump);
      window.removeEventListener("storage", bump);
    };
  }, []);

  return version;
};

export const usePosDeveloperSession = () => {
  const [, setVersion] = useState(0);
  const expiresAt = getPosDeveloperSessionExpiry();

  useEffect(() => {
    const refresh = () => setVersion((value) => value + 1);
    window.addEventListener("storage", refresh);
    return () => window.removeEventListener("storage", refresh);
  }, []);

  useEffect(() => {
    if (!expiresAt) return undefined;

    const remainingMs = expiresAt * 1000 - Date.now();
    if (remainingMs <= 0) return undefined;

    const timeoutId = window.setTimeout(
      () => setVersion((value) => value + 1),
      remainingMs + 25,
    );
    return () => window.clearTimeout(timeoutId);
  }, [expiresAt]);

  return isPosDeveloperSession();
};

export const usePosRoleAccessConfig = () => {
  usePosRoleAccessVersion();
  return getStoredPosRoleAccessConfig();
};

export const usePosRoleOptions = () => {
  const apiHost = useApiHost();
  const config = usePosRoleAccessConfig();

  useEffect(() => {
    if (!apiHost) return undefined;
    let cancelled = false;

    hydratePosRoleAccessForHost(apiHost).catch(() => {
      if (cancelled) return;
      // Normalized cached/default roles remain available while offline.
    });

    return () => {
      cancelled = true;
    };
  }, [apiHost]);

  return useMemo(() => getActivePosRoleOptions(config), [config]);
};

export const useHydratePosRoleAccessSettings = () => {
  const apiHost = useApiHost();
  const { isAuthenticated, userId } = useZustandLoginCred();

  useEffect(() => {
    const hasStoredSession = Boolean(localStorage.getItem("access_token"));
    if ((!isAuthenticated && !hasStoredSession) || !apiHost) return undefined;

    let cancelled = false;
    let timeoutId;
    const refresh = async (force = false) => {
      if (cancelled || !localStorage.getItem("access_token")) return;
      window.clearTimeout(timeoutId);
      let retryDelay = 60_000;
      try {
        await hydratePosRoleAccessForHost(apiHost, { force });
      } catch {
        // The last normalized cache remains available while temporarily offline.
        retryDelay = 5_000;
      }
      if (!cancelled) {
        window.clearTimeout(timeoutId);
        timeoutId = window.setTimeout(() => refresh(true), retryDelay);
      }
    };

    const handleFocus = () => refresh(true);
    const handleStorage = () => refresh();
    refresh();
    window.addEventListener("focus", handleFocus);
    window.addEventListener("online", handleFocus);
    window.addEventListener("storage", handleStorage);

    return () => {
      cancelled = true;
      window.removeEventListener("focus", handleFocus);
      window.removeEventListener("online", handleFocus);
      window.removeEventListener("storage", handleStorage);
      window.clearTimeout(timeoutId);
    };
  }, [apiHost, isAuthenticated, userId]);
};
