import '../core/api_client.dart';
import '../models/visit_request.dart';

/// Mirrors webapp/src/api/visitRequests.ts. Shared by the user (create/list
/// their own requests) and the PM (confirm/schedule on their listings).
class VisitsApi {
  const VisitsApi._();
  static const instance = VisitsApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<VisitRequest>> list() async {
    final r = await _c.get('/visit-requests');
    return r.list.map(VisitRequest.fromJson).toList();
  }

  Future<VisitRequest> create(int listingId, {String? preferredAt, String? notes}) async =>
      VisitRequest.fromJson((await _c.post('/visit-requests', body: {
        'listing_id': listingId,
        'preferred_at': preferredAt,
        'notes': notes,
      })).map);

  Future<VisitRequest> updateStatus(int id, String status, {String? scheduledAt}) async =>
      VisitRequest.fromJson((await _c.put('/visit-requests/$id/status', body: {
        'status': status,
        'scheduled_at': scheduledAt,
      })).map);

  Future<VisitRequest> cancel(int id) async => VisitRequest.fromJson((await _c.post('/visit-requests/$id/cancel')).map);
}
