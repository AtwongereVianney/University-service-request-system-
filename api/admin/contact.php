<?php

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../security/AdminAuth.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    runAdminApi('GET', function ($database) {
        $result = mysqli_query($database, 'SELECT * FROM contact_info WHERE id = 1');
        $contact = mysqli_fetch_assoc($result);
        mysqli_free_result($result);
        Http::sendJson(array('data' => $contact), 200);
    });
    exit;
}

runAdminApi('POST', function ($database) {
    $payload = Http::readJson();
    $fields = array(
        'office_name' => 120,
        'address_line_1' => 180,
        'address_line_2' => 180,
        'city_country' => 120,
        'student_services_email' => 254,
        'ict_support_email' => 254,
        'front_desk_phone' => 40,
        'ict_helpdesk_phone' => 40,
        'weekday_hours' => 120,
        'saturday_hours' => 120,
        'holiday_hours' => 120,
    );
    $values = array();

    foreach ($fields as $field => $limit) {
        $value = isset($payload[$field]) && is_string($payload[$field]) ? trim($payload[$field]) : '';
        if ($value === '' || strlen($value) > $limit) {
            throw new InvalidArgumentException('Complete every office information field within its length limit.');
        }
        $values[$field] = $value;
    }

    foreach (array('student_services_email', 'ict_support_email') as $emailField) {
        if (!filter_var($values[$emailField], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Enter valid email addresses for the office contacts.');
        }
    }

    $statement = mysqli_prepare(
        $database,
        'UPDATE contact_info
         SET office_name = ?, address_line_1 = ?, address_line_2 = ?, city_country = ?,
             student_services_email = ?, ict_support_email = ?, front_desk_phone = ?,
             ict_helpdesk_phone = ?, weekday_hours = ?, saturday_hours = ?, holiday_hours = ?
         WHERE id = 1'
    );
    mysqli_stmt_bind_param(
        $statement,
        'sssssssssss',
        $values['office_name'],
        $values['address_line_1'],
        $values['address_line_2'],
        $values['city_country'],
        $values['student_services_email'],
        $values['ict_support_email'],
        $values['front_desk_phone'],
        $values['ict_helpdesk_phone'],
        $values['weekday_hours'],
        $values['saturday_hours'],
        $values['holiday_hours']
    );
    mysqli_stmt_execute($statement);
    mysqli_stmt_close($statement);

    Http::sendJson(array('data' => array('saved' => true)), 200);
});
