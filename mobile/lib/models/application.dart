int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

int _toIntOr(dynamic v, int fallback) => _toInt(v) ?? fallback;

/// Mirrors webapp/src/api/propertyApplications.ts's PropertyApplication.
class PropertyApplication {
  PropertyApplication({
    required this.id,
    required this.listingId,
    required this.listingTitle,
    required this.applicantId,
    required this.applicantName,
    required this.applicantPhone,
    required this.status,
    required this.leaseId,
    required this.createdAt,
  });

  final int id;
  final int listingId;
  final String? listingTitle;
  final int applicantId;
  final String? applicantName;
  final String? applicantPhone;
  final String status;
  final int? leaseId;
  final String createdAt;

  bool get isTerminal => status == 'rejected' || status == 'withdrawn' || status == 'approved';

  factory PropertyApplication.fromJson(Map<String, dynamic> j) => PropertyApplication(
        id: _toIntOr(j['id'], 0),
        listingId: _toIntOr(j['listing_id'], 0),
        listingTitle: j['listing_title'] as String?,
        applicantId: _toIntOr(j['applicant_id'], 0),
        applicantName: j['applicant_name'] as String?,
        applicantPhone: j['applicant_phone'] as String?,
        status: j['status'] as String? ?? 'applied',
        leaseId: _toInt(j['lease_id']),
        createdAt: j['created_at'] as String? ?? '',
      );
}
