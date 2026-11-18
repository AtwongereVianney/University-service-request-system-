<?php

require_once __DIR__ . '/bootstrap.php';

// Convert a value into safe text before placing it inside an HTML page.
function escapeRequestHtml($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Show a response page and stop the script so no more output is added.
function sendRequestPage($title, $message, $statusCode, $requestSummaryHtml = '')
{
    http_response_code($statusCode);
    header('Content-Type: text/html; charset=utf-8');

    // Escape text that may come from the user. The summary is built below
    // from individually escaped values, so it can contain simple HTML markup.
    $safeTitle = escapeRequestHtml($title);
    $safeMessage = escapeRequestHtml($message);

    echo <<<HTML
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$safeTitle} | USRS</title>
    <link rel="stylesheet" href="../src/css/style.css">
  </head>
  <body>
    <main class="shell section">
      <section class="form-feedback" role="status">
        <h1>{$safeTitle}</h1>
        <p>{$safeMessage}</p>
        {$requestSummaryHtml}
        <p><a class="btn btn-primary" href="../pages/request.html">Return to the request form</a></p>
      </section>
    </main>
  </body>
</html>
HTML;
    exit;
}

// Check the submitted fields and return trimmed, validated values.
function validateRequestValues($submittedForm)
{
    // These are the maximum lengths accepted by the form and database.
    $maximumLengths = array(
        'fullName' => 150,
        'regNumber' => 50,
        'phone' => 40,
        'email' => 254,
        'serviceCategory' => 50,
        'subject' => 200,
        'description' => 1000,
    );
    $validatedValues = array();

    foreach ($maximumLengths as $fieldName => $maximumLength) {
        // Ignore missing or non-text values, then remove extra spaces at either end.
        $value = isset($submittedForm[$fieldName]) && is_string($submittedForm[$fieldName])
            ? trim($submittedForm[$fieldName])
            : '';

        // Count Unicode characters rather than bytes, so non-English names
        // are checked against the same character limits as other text.
        $length = preg_match_all('/./us', $value);

        if ($length === false) {
            throw new InvalidArgumentException(ucfirst($fieldName) . ' must contain valid UTF-8 text.');
        }

        if ($length > $maximumLength) {
            throw new InvalidArgumentException(ucfirst($fieldName) . ' is too long.');
        }

        $validatedValues[$fieldName] = $value;
    }

    // Phone is optional; all other listed fields must have a value.
    $requiredFields = array('fullName', 'regNumber', 'email', 'serviceCategory', 'subject', 'description');
    foreach ($requiredFields as $fieldName) {
        if ($validatedValues[$fieldName] === '') {
            throw new InvalidArgumentException('Please complete all required fields.');
        }
    }

    if (!filter_var($validatedValues['email'], FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Enter a valid email address.');
    }

    return $validatedValues;
}

// This page only accepts form submissions sent with the POST method.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    sendRequestPage('Method not allowed', 'Submit requests using the request form.', 405);
}

try {
    // Validate the form, connect to the database, and confirm the chosen
    // service is still active before saving the request.
    $validatedValues = validateRequestValues($_POST);
    $database = connectToDatabase();
    $selectedService = findServiceBySlug($database, $validatedValues['serviceCategory']);

    if (!$selectedService) {
        throw new InvalidArgumentException('Choose an available service category.');
    }

    // Save the request and receive the data needed for the confirmation page.
    $savedRequest = createServiceRequest($database, $validatedValues, $selectedService);
    $reference = escapeRequestHtml($savedRequest['reference']);
    $fullName = escapeRequestHtml($savedRequest['fullName']);
    $regNumber = escapeRequestHtml($savedRequest['regNumber']);
    $email = escapeRequestHtml($savedRequest['email']);
    $serviceName = escapeRequestHtml($savedRequest['serviceName']);
    $office = escapeRequestHtml($savedRequest['office']);
    $subject = escapeRequestHtml($savedRequest['subject']);
    $submittedAt = escapeRequestHtml($savedRequest['submittedAt']);

    $requestSummaryHtml = <<<HTML
<dl>
  <dt>Reference</dt><dd><strong>{$reference}</strong></dd>
  <dt>Student</dt><dd>{$fullName} ({$regNumber})</dd>
  <dt>Email</dt><dd>{$email}</dd>
  <dt>Service</dt><dd>{$serviceName}</dd>
  <dt>Handled by</dt><dd>{$office}</dd>
  <dt>Subject</dt><dd>{$subject}</dd>
  <dt>Submitted</dt><dd>{$submittedAt}</dd>
</dl>
<p>Keep this reference for follow-up with the service desk.</p>
HTML;

    sendRequestPage(
        'Your request has been saved',
        'Your request has been submitted successfully.',
        201,
        $requestSummaryHtml
    );
} catch (InvalidArgumentException $error) {
    // Show validation problems to the user without exposing internal details.
    sendRequestPage('Unable to submit request', $error->getMessage(), 422);
} catch (mysqli_sql_exception $error) {
    // Log the technical cause for maintainers; show a safe message to the user.
    error_log('USRS database error: ' . $error->getMessage());
    sendRequestPage('Service temporarily unavailable', 'Your request could not be saved right now. Please try again later.', 503);
} catch (Throwable $error) {
    // Catch any other unexpected error so the visitor receives a useful page.
    error_log('USRS request error: ' . $error->getMessage());
    sendRequestPage('Request could not be completed', 'Your request could not be completed. Please try again later.', 500);
}
