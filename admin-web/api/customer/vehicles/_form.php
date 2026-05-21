<?php

declare(strict_types=1);

/**
 * Shared form helpers for vehicles create/update endpoints.
 * Not an endpoint itself — only intended for require_once.
 */

// Keep this list in sync with the Flutter dropdown
// (customer-app/lib/features/vehicles/models/vehicle.dart).
const VEHICLE_CATEGORIES = ['Car', 'Bike', 'Van', 'SUV', 'Bus', 'Truck', 'Other'];

/**
 * Read + normalise + validate the vehicle form body.
 * Returns [plate_number, make, vehicle_type, color] on success,
 * or calls api_error(422, ...) with field-level errors on failure.
 */
function vehicles_validate_form(array $body): array
{
    $plate    = strtoupper(api_str($body, 'plate_number'));
    $plate    = trim(preg_replace('/\s+/', ' ', $plate) ?? '');
    $make     = api_str($body, 'make');
    $category = api_str($body, 'vehicle_type');
    $color    = api_str($body, 'color');

    $errors = [];
    if ($plate === '' || mb_strlen($plate) < 2) {
        $errors['plate_number'] = 'Registration number is required.';
    } elseif (mb_strlen($plate) > 30) {
        $errors['plate_number'] = 'Registration number is too long.';
    }
    if ($make === '') {
        $errors['make'] = 'Make is required.';
    } elseif (mb_strlen($make) > 80) {
        $errors['make'] = 'Make is too long.';
    }
    if ($category === '') {
        $errors['vehicle_type'] = 'Category is required.';
    } elseif (!in_array($category, VEHICLE_CATEGORIES, true)) {
        $errors['vehicle_type'] = 'Pick a valid category.';
    }
    if ($color === '') {
        $errors['color'] = 'Color is required.';
    } elseif (mb_strlen($color) > 50) {
        $errors['color'] = 'Color is too long.';
    }

    if ($errors) api_error(422, 'Please fix the highlighted fields.', $errors);

    return [$plate, $make, $category, $color];
}
