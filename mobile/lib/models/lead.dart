int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

int _toIntOr(dynamic v, int fallback) => _toInt(v) ?? fallback;

/// Mirrors webapp/src/api/leads.ts's Lead.
class Lead {
  Lead({
    required this.id,
    required this.listingId,
    required this.listingTitle,
    required this.userId,
    required this.name,
    required this.phone,
    required this.message,
    required this.preferredMoveDate,
    required this.occupancy,
    required this.source,
    required this.status,
    required this.createdAt,
  });

  final int id;
  final int listingId;
  final String? listingTitle;
  final int? userId;
  final String name;
  final String? phone;
  final String? message;
  final String? preferredMoveDate;
  final String? occupancy;
  final String source;
  final String status;
  final String createdAt;

  factory Lead.fromJson(Map<String, dynamic> j) => Lead(
        id: _toIntOr(j['id'], 0),
        listingId: _toIntOr(j['listing_id'], 0),
        listingTitle: j['listing_title'] as String?,
        userId: _toInt(j['user_id']),
        name: j['name'] as String? ?? '',
        phone: j['phone'] as String?,
        message: j['message'] as String?,
        preferredMoveDate: j['preferred_move_date'] as String?,
        occupancy: j['occupancy'] as String?,
        source: j['source'] as String? ?? 'interest',
        status: j['status'] as String? ?? 'new',
        createdAt: j['created_at'] as String? ?? '',
      );
}
