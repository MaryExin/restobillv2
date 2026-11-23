// Keep valid API payloads unchanged, including existing JSON error responses.
// Missing routes and failed PHP requests can otherwise surface as raw JSON errors.
export async function readApiJsonResponse(response, { saving = false } = {}) {
  const status = Number(response.status) || 0;
  const statusText = status ? ` (HTTP ${status})` : "";
  const failure = (kind) => {
    const message = status === 404
      ? "The API endpoint was not found (HTTP 404). Update the backend to match this app."
      : saving
        ? `The server did not confirm whether the record was saved${statusText}. Reload the records before retrying.`
        : `The server returned ${kind === "empty" ? "an empty" : "an invalid"} response${statusText}. Check the backend service and try again.`;
    const error = new Error(message);
    error.name = "ApiResponseError";
    error.status = status;
    error.code = status === 404 ? "API_NOT_FOUND" : kind === "empty" ? "EMPTY_RESPONSE" : "INVALID_RESPONSE";
    return error;
  };

  let text;
  try {
    text = (await response.text()).replace(/^\uFEFF/, "");
  } catch (error) {
    if (error?.name === "AbortError") throw error;
    throw failure("invalid");
  }
  if (!text.trim()) throw failure("empty");
  try {
    return JSON.parse(text);
  } catch {
    // Do not expose raw HTML, PHP diagnostics, paths or credentials in the UI.
    throw failure("invalid");
  }
}
