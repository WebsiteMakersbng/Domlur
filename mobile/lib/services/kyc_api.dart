import '../core/api_client.dart';

/// A tenant's KYC submission as seen by their PM. Mirrors
/// webapp/src/api/pmTenantKyc.ts's PendingKyc — every status, not
/// pending-only (per the fix made this session), so a PM can see who's
/// already verified, not just who's waiting.
class PendingKyc {
  PendingKyc({
    required this.id,
    required this.tenantId,
    required this.tenantName,
    required this.tenantPhone,
    required this.kycStatus,
    required this.kycRejectionReason,
    required this.hasDocument,
    required this.documentEndpoint,
    required this.submittedAt,
  });

  final int id;
  final int? tenantId;
  final String? tenantName;
  final String? tenantPhone;
  final String kycStatus;
  final String? kycRejectionReason;
  final bool hasDocument;
  final String? documentEndpoint;
  final String submittedAt;

  factory PendingKyc.fromJson(Map<String, dynamic> j) => PendingKyc(
        id: j['id'] as int? ?? 0,
        tenantId: j['tenant_id'] as int?,
        tenantName: j['tenant_name'] as String?,
        tenantPhone: j['tenant_phone'] as String?,
        kycStatus: j['kyc_status'] as String? ?? 'pending',
        kycRejectionReason: j['kyc_rejection_reason'] as String?,
        hasDocument: j['has_document'] as bool? ?? false,
        documentEndpoint: j['document_endpoint'] as String?,
        submittedAt: j['submitted_at'] as String? ?? '',
      );
}

/// PM-side KYC review. Mirrors webapp/src/api/pmTenantKyc.ts.
class PmKycApi {
  const PmKycApi._();
  static const instance = PmKycApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<PendingKyc>> pending() async {
    final r = await _c.get('/pm/tenant-kyc/pending');
    return r.list.map(PendingKyc.fromJson).toList();
  }

  Future<void> review(int tenantProfileId, String status, {String? rejectionReason}) =>
      _c.put('/pm/tenant-kyc/$tenantProfileId/review', body: {
        'kyc_status': status,
        'kyc_rejection_reason': rejectionReason,
      });

  String documentUrl(int tenantProfileId) => '/pm/tenant-kyc/$tenantProfileId/document';
}
