int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

int _toIntOr(dynamic v, int fallback) => _toInt(v) ?? fallback;

/// Mirrors webapp/src/api/leases.ts + pmLeases.ts — one Lease model covers
/// both the tenant's own view and the PM's view; tenant_id/name/phone are
/// simply null when fetched via the tenant-side /me/leases endpoint, since
/// that response never includes them.
class DepositDeduction {
  DepositDeduction({required this.reason, required this.amount, required this.createdAt});

  final String reason;
  final int amount;
  final String createdAt;

  factory DepositDeduction.fromJson(Map<String, dynamic> j) => DepositDeduction(
        reason: j['reason'] as String? ?? '',
        amount: _toIntOr(j['amount'], 0),
        createdAt: j['created_at'] as String? ?? '',
      );
}

class LeaseSignatureRecord {
  LeaseSignatureRecord({required this.userId, required this.signedName, required this.signedAt});

  final int userId;
  final String signedName;
  final String signedAt;

  factory LeaseSignatureRecord.fromJson(Map<String, dynamic> j) => LeaseSignatureRecord(
        userId: _toIntOr(j['user_id'], 0),
        signedName: j['signed_name'] as String? ?? '',
        signedAt: j['signed_at'] as String? ?? '',
      );
}

class Lease {
  Lease({
    required this.id,
    required this.listingId,
    required this.listingTitle,
    required this.startDate,
    required this.endDate,
    required this.rentAmount,
    required this.depositAmount,
    required this.depositStatus,
    required this.depositDeductions,
    required this.status,
    required this.renewalRequestedAt,
    required this.moveInChecklist,
    required this.moveOutChecklist,
    required this.signatures,
    required this.pmSigned,
    required this.tenantSigned,
    this.tenantId,
    this.tenantName,
    this.tenantPhone,
  });

  final int id;
  final int listingId;
  final String? listingTitle;
  final String startDate;
  final String? endDate;
  final int rentAmount;
  final int? depositAmount;
  final String depositStatus;
  final List<DepositDeduction> depositDeductions;
  final String status;
  final String? renewalRequestedAt;
  final Map<String, bool> moveInChecklist;
  final Map<String, bool> moveOutChecklist;
  final List<LeaseSignatureRecord> signatures;
  final bool pmSigned;
  final bool tenantSigned;

  /// Only present when fetched via the PM's /leases endpoint.
  final int? tenantId;
  final String? tenantName;
  final String? tenantPhone;

  bool mySigned(int userId) => signatures.any((s) => s.userId == userId);
  bool get bothSigned => pmSigned && tenantSigned;

  factory Lease.fromJson(Map<String, dynamic> j) => Lease(
        id: _toIntOr(j['id'], 0),
        listingId: _toIntOr(j['listing_id'], 0),
        listingTitle: j['listing_title'] as String?,
        startDate: j['start_date'] as String? ?? '',
        endDate: j['end_date'] as String?,
        rentAmount: _toIntOr(j['rent_amount'], 0),
        depositAmount: _toInt(j['deposit_amount']),
        depositStatus: j['deposit_status'] as String? ?? 'held',
        depositDeductions: (j['deposit_deductions'] as List? ?? const [])
            .map((e) => DepositDeduction.fromJson((e as Map).cast<String, dynamic>()))
            .toList(),
        status: j['status'] as String? ?? 'active',
        renewalRequestedAt: j['renewal_requested_at'] as String?,
        moveInChecklist: ((j['move_in_checklist'] as Map?) ?? const {}).cast<String, bool>(),
        moveOutChecklist: ((j['move_out_checklist'] as Map?) ?? const {}).cast<String, bool>(),
        signatures: (j['signatures'] as List? ?? const [])
            .map((e) => LeaseSignatureRecord.fromJson((e as Map).cast<String, dynamic>()))
            .toList(),
        pmSigned: j['pm_signed'] as bool? ?? false,
        tenantSigned: j['tenant_signed'] as bool? ?? false,
        tenantId: _toInt(j['tenant_id']),
        tenantName: j['tenant_name'] as String?,
        tenantPhone: j['tenant_phone'] as String?,
      );
}

class RentPayment {
  RentPayment({
    required this.id,
    required this.leaseId,
    required this.periodMonth,
    required this.dueDate,
    required this.amount,
    required this.status,
    required this.paidAt,
  });

  final int id;
  final int? leaseId;
  final String periodMonth;
  final String? dueDate;
  final int amount;
  final String status;
  final String? paidAt;

  factory RentPayment.fromJson(Map<String, dynamic> j) => RentPayment(
        id: _toIntOr(j['id'], 0),
        leaseId: _toInt(j['lease_id']),
        periodMonth: j['period_month'] as String? ?? '',
        dueDate: j['due_date'] as String?,
        amount: _toIntOr(j['amount'], 0),
        status: j['status'] as String? ?? 'due',
        paidAt: j['paid_at'] as String?,
      );
}

class RazorpayOrder {
  RazorpayOrder({required this.orderId, required this.amount, required this.currency, required this.keyId});

  final String orderId;
  final int amount;
  final String currency;
  final String keyId;

  factory RazorpayOrder.fromJson(Map<String, dynamic> j) => RazorpayOrder(
        orderId: j['order_id'] as String? ?? '',
        amount: _toIntOr(j['amount'], 0),
        currency: j['currency'] as String? ?? 'INR',
        keyId: j['key_id'] as String? ?? '',
      );
}

/// Mirrors webapp/src/api/leases.ts's TenantProfile — the tenant's own KYC +
/// occupation/emergency-contact record.
class TenantProfile {
  TenantProfile({
    required this.occupation,
    required this.budgetLocality,
    required this.kycStatus,
    required this.kycRejectionReason,
    required this.hasKycDocument,
    required this.leaseStart,
    required this.leaseExpiry,
    required this.emergencyContact,
    required this.listingTitle,
    required this.listingLocality,
    required this.rentPayments,
  });

  final String? occupation;
  final String? budgetLocality;
  final String? kycStatus;
  final String? kycRejectionReason;
  final bool hasKycDocument;
  final String? leaseStart;
  final String? leaseExpiry;
  final String? emergencyContact;
  final String? listingTitle;
  final String? listingLocality;
  final List<RentPayment> rentPayments;

  bool get profileComplete => occupation != null && occupation!.isNotEmpty && emergencyContact != null && emergencyContact!.isNotEmpty;

  factory TenantProfile.fromJson(Map<String, dynamic> j) {
    final listing = (j['listing'] as Map?)?.cast<String, dynamic>();
    return TenantProfile(
      occupation: j['occupation'] as String?,
      budgetLocality: j['budget_locality'] as String?,
      kycStatus: j['kyc_status'] as String?,
      kycRejectionReason: j['kyc_rejection_reason'] as String?,
      hasKycDocument: j['has_kyc_document'] as bool? ?? false,
      leaseStart: j['lease_start'] as String?,
      leaseExpiry: j['lease_expiry'] as String?,
      emergencyContact: j['emergency_contact'] as String?,
      listingTitle: listing?['title'] as String?,
      listingLocality: listing?['locality'] as String?,
      rentPayments: (j['rent_payments'] as List? ?? const [])
          .map((e) => RentPayment.fromJson((e as Map).cast<String, dynamic>()))
          .toList(),
    );
  }
}
