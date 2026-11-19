int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

int _toIntOr(dynamic v, int fallback) => _toInt(v) ?? fallback;

double? _toDouble(dynamic v) {
  if (v == null) return null;
  if (v is double) return v;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString());
}

/// Curated list, matching TechnicianController::TYPES on the backend — not a
/// hardcoded enum on this side either; ideally read via TechniciansApi.types()
/// at runtime, this const is just the offline/fallback copy for that dropdown.
const technicianTypes = [
  'plumber', 'electrician', 'carpenter', 'appliance_repair', 'painter',
  'pest_control', 'cleaning', 'hvac', 'general_maintenance', 'other',
];

const technicianTypeLabels = {
  'plumber': 'Plumber',
  'electrician': 'Electrician',
  'carpenter': 'Carpenter',
  'appliance_repair': 'Appliance repair',
  'painter': 'Painter',
  'pest_control': 'Pest control',
  'cleaning': 'Cleaning',
  'hvac': 'HVAC',
  'general_maintenance': 'General maintenance',
  'other': 'Other',
};

/// Mirrors webapp/src/api/technicians.ts's Technician.
class Technician {
  Technician({
    required this.id,
    required this.userId,
    required this.name,
    required this.phone,
    required this.type,
    required this.status,
    required this.jobsCompletedCount,
    required this.averageRating,
  });

  final int id;
  final int userId;
  final String? name;
  final String? phone;
  final String? type;
  final String status;
  final int jobsCompletedCount;
  final double? averageRating;

  bool get isActive => status == 'active';
  String get typeLabel => technicianTypeLabels[type] ?? type ?? '';

  factory Technician.fromJson(Map<String, dynamic> j) => Technician(
        id: _toIntOr(j['id'], 0),
        userId: _toIntOr(j['user_id'], 0),
        name: j['name'] as String?,
        phone: j['phone'] as String?,
        type: j['type'] as String?,
        status: j['status'] as String? ?? 'active',
        jobsCompletedCount: _toIntOr(j['jobs_completed_count'], 0),
        averageRating: _toDouble(j['average_rating']),
      );
}
