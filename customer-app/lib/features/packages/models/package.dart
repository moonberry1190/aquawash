class Package {
  const Package({
    required this.id,
    required this.name,
    required this.tagline,
    required this.features,
    this.basePrice,
    this.durationMin,
  });

  final String id;
  final String name;
  final String tagline;
  final List<String> features;
  final double? basePrice;
  final int? durationMin;

  factory Package.fromJson(Map<String, dynamic> json) => Package(
        id: json['id'].toString(),
        name: (json['name'] ?? '').toString(),
        tagline: (json['tagline'] ?? '').toString(),
        features: ((json['features'] as List?) ?? const [])
            .map((e) => e.toString())
            .where((s) => s.isNotEmpty)
            .toList(),
        basePrice: _asDouble(json['base_price']),
        durationMin: json['estimated_duration_min'] is int
            ? json['estimated_duration_min'] as int
            : int.tryParse('${json['estimated_duration_min']}'),
      );

  static double? _asDouble(Object? v) {
    if (v == null) return null;
    if (v is num) return v.toDouble();
    return double.tryParse(v.toString());
  }
}
