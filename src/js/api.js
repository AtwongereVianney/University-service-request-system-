export async function readApiResponse(response) {
  let body;

  try {
    body = await response.text();
  } catch (error) {
    throw new Error('The service response could not be read. Check the PHP API server log.');
  }

  try {
    return JSON.parse(body);
  } catch (error) {
    const status = response.status;
    const trimmedBody = body.trim();
    const isHtml = /^(<!doctype\s+html|<html\b|<br\s*\/?>|<b>)/i.test(trimmedBody);

    if ([502, 503, 504].includes(status)) {
      throw new Error('The service is temporarily unavailable (HTTP ' + status + '). Check that the PHP API server is running.');
    }

    if (!trimmedBody) {
      throw new Error('The service returned an empty response (HTTP ' + status + '). Check the PHP API server log.');
    }

    if (isHtml || response.headers.get('Content-Type')?.includes('text/html')) {
      throw new Error('The API returned a web page instead of data (HTTP ' + status + '). Check the PHP API server log.');
    }

    throw new Error('The API returned malformed JSON (HTTP ' + status + '). Check the PHP API server log.');
  }
}

export async function apiRequest(path, options = {}) {
  let response;

  try {
    response = await fetch(path, options);
  } catch (error) {
    throw new Error('Cannot reach the service right now. Check that the PHP API is running.');
  }

  const result = await readApiResponse(response);

  if (!response.ok) {
    throw new Error(result.error || 'The request could not be completed.');
  }

  return result.data;
}
