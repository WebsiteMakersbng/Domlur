import 'dart:io';

import 'package:dio/dio.dart';

import '../core/api_client.dart';
import '../models/lease.dart';

/// Tenant-side lease + KYC/profile actions. Mirrors webapp/src/api/leases.ts.
class LeasesApi {
  const LeasesApi._();
  static const instance = LeasesApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<Lease>> mine() async {
    final r = await _c.get('/me/leases');
    return r.list.map(Lease.fromJson).toList();
  }

  Future<Lease> requestRenewal(int id) async => Lease.fromJson((await _c.post('/leases/$id/renewal-request')).map);

  Future<Lease> sign(int id, String signedName) async =>
      Lease.fromJson((await _c.post('/leases/$id/sign', body: {'signed_name': signedName, 'agree': true})).map);

  Future<TenantProfile> tenantProfile() async => TenantProfile.fromJson((await _c.get('/me/tenant-profile')).map);

  /// `kycFile` is optional — this also updates plain occupation/emergency-contact fields.
  Future<TenantProfile> updateTenantProfile({
    String? occupation,
    String? emergencyContact,
    String? budgetLocality,
    File? kycFile,
  }) async {
    final form = FormData();
    if (occupation != null) form.fields.add(MapEntry('occupation', occupation));
    if (emergencyContact != null) form.fields.add(MapEntry('emergency_contact', emergencyContact));
    if (budgetLocality != null) form.fields.add(MapEntry('budget_locality', budgetLocality));
    if (kycFile != null) {
      form.files.add(MapEntry('kyc_document', await MultipartFile.fromFile(kycFile.path)));
    }
    // Laravel reads PUT-via-POST form uploads through this override, same convention
    // the web app relies on (api.putForm()).
    form.fields.add(const MapEntry('_method', 'PUT'));
    final r = await _c.postMultipart('/me/tenant-profile', form);
    return TenantProfile.fromJson(r.map);
  }

  String kycDocumentUrl() => '/me/tenant-profile/kyc-document';

  Future<RazorpayOrder> createRazorpayOrder(int rentPaymentId) async =>
      RazorpayOrder.fromJson((await _c.post('/rent-payments/$rentPaymentId/razorpay/order')).map);
}

class InviteTenantInput {
  InviteTenantInput({
    required this.name,
    required this.phone,
    this.startDate,
    this.endDate,
    this.rentAmount,
    this.depositAmount,
    this.emergencyContact,
  });

  final String name;
  final String phone;
  final String? startDate;
  final String? endDate;
  final int? rentAmount;
  final int? depositAmount;
  final String? emergencyContact;

  Map<String, dynamic> toJson() => {
        'name': name,
        'phone': phone,
        'start_date': startDate,
        'end_date': endDate,
        'rent_amount': rentAmount,
        'deposit_amount': depositAmount,
        'emergency_contact': emergencyContact,
      };
}

/// PM-side lease management. Mirrors webapp/src/api/pmLeases.ts.
class PmLeasesApi {
  const PmLeasesApi._();
  static const instance = PmLeasesApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<Lease>> list() async {
    final r = await _c.get('/leases');
    return r.list.map(Lease.fromJson).toList();
  }

  Future<Lease> updateStatus(int id, String status) async =>
      Lease.fromJson((await _c.put('/leases/$id/status', body: {'status': status})).map);

  Future<List<RentPayment>> payments(int leaseId) async {
    final r = await _c.get('/leases/$leaseId/rent-payments');
    return r.list.map(RentPayment.fromJson).toList();
  }

  Future<RentPayment> addPayment(int leaseId, {required int amount, required String periodMonth, String? dueDate}) async =>
      RentPayment.fromJson((await _c.post('/leases/$leaseId/rent-payments', body: {
        'amount': amount,
        'period_month': periodMonth,
        'due_date': dueDate,
      })).map);

  Future<RentPayment> markPaid(int paymentId) async =>
      RentPayment.fromJson((await _c.post('/rent-payments/$paymentId/mark-paid')).map);

  Future<Lease> renew(int id, {int? rentAmount, int? depositAmount}) async =>
      Lease.fromJson((await _c.post('/leases/$id/renew', body: {
        'rent_amount': rentAmount,
        'deposit_amount': depositAmount,
      })).map);

  Future<Lease> addDepositDeduction(int id, {required String reason, required int amount}) async =>
      Lease.fromJson((await _c.post('/leases/$id/deposit/deduction', body: {'reason': reason, 'amount': amount})).map);

  Future<Lease> refundDeposit(int id) async => Lease.fromJson((await _c.post('/leases/$id/deposit/refund')).map);

  Future<Lease> sign(int id, String signedName) async =>
      Lease.fromJson((await _c.post('/leases/$id/sign', body: {'signed_name': signedName, 'agree': true})).map);

  /// Walk-in tenant onboarding — a tenant who never applied through the app.
  Future<Map<String, dynamic>> inviteTenant(int listingId, InviteTenantInput input) async =>
      (await _c.post('/listings/$listingId/tenants', body: input.toJson())).map;
}
