import 'package:flutter/material.dart';

/// Keep in sync with VEHICLE_CATEGORIES in
/// admin-web/api/customer/vehicles/_form.php.
const List<String> vehicleCategories = [
  'Car', 'Bike', 'Van', 'SUV', 'Bus', 'Truck', 'Other',
];

class Vehicle {
  const Vehicle({
    required this.id,
    required this.plateNumber,
    required this.make,
    required this.category,
    required this.color,
    this.model,
    this.createdAt,
  });

  final String id;
  final String plateNumber;
  final String make;

  /// Maps to `vehicle_type` on the DB side.
  final String category;
  final String color;

  /// Present in DB schema but not shown in the short form.
  final String? model;
  final DateTime? createdAt;

  factory Vehicle.fromJson(Map<String, dynamic> json) => Vehicle(
        id: json['id'].toString(),
        plateNumber: (json['plate_number'] ?? '').toString(),
        make: (json['make'] ?? '').toString(),
        category: (json['vehicle_type'] ?? '').toString(),
        color: (json['color'] ?? '').toString(),
        model: json['model'] as String?,
        createdAt: _parseTs(json['created_at']),
      );

  static DateTime? _parseTs(Object? v) {
    if (v is String && v.isNotEmpty) {
      return DateTime.tryParse(v.replaceFirst(' ', 'T'));
    }
    return null;
  }
}

/// Icon associated with each category — used on list rows and the dropdown.
IconData iconForCategory(String category) {
  switch (category) {
    case 'Car':
      return Icons.directions_car_rounded;
    case 'Bike':
      return Icons.two_wheeler_rounded;
    case 'Van':
      return Icons.airport_shuttle_rounded;
    case 'SUV':
      return Icons.directions_car_filled_rounded;
    case 'Bus':
      return Icons.directions_bus_rounded;
    case 'Truck':
      return Icons.local_shipping_rounded;
    default:
      return Icons.commute_rounded;
  }
}
