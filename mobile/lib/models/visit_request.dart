int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

int _toIntOr(dynamic v, int fallback) => _toInt(v) ?? fallback;

/// Mirrors webapp/src/api/visitRequests.ts's VisitRequest.
class VisitRequest {
  VisitRequest({
    required this.id,
    required this.listingId,
    required this.listingTitle,
    required this.requesterName,
    required this.requestedAt,
    required this.preferredAt,
    required this.scheduledAt,
    required this.status,
    required this.notes,
  });

  final int id;
  final int listingId;
  final String? listingTitle;
  final String? requesterName;
  final String requestedAt;
  final String? preferredAt;
  final String? scheduledAt;
  final String status;
  final String? notes;

  factory VisitRequest.fromJson(Map<String, dynamic> j) => VisitRequest(
        id: _toIntOr(j['id'], 0),
        listingId: _toIntOr(j['listing_id'], 0),
        listingTitle: j['listing_title'] as String?,
        requesterName: j['requester_name'] as String?,
        requestedAt: j['requested_at'] as String? ?? '',
        preferredAt: j['preferred_at'] as String?,
        scheduledAt: j['scheduled_at'] as String?,
        status: j['status'] as String? ?? 'requested',
        notes: j['notes'] as String?,
      );
}
