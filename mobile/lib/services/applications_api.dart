import '../core/api_client.dart';
import '../models/application.dart';

/// Mirrors webapp/src/api/propertyApplications.ts.
class ApplicationsApi {
  const ApplicationsApi._();
  static const instance = ApplicationsApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<PropertyApplication>> list() async {
    final r = await _c.get('/property-applications');
    return r.list.map(PropertyApplication.fromJson).toList();
  }

  Future<PropertyApplication> apply(int listingId) async =>
      PropertyApplication.fromJson((await _c.post('/property-applications', body: {'listing_id': listingId})).map);

  Future<PropertyApplication> updateStatus(int id, String status) async =>
      PropertyApplication.fromJson((await _c.put('/property-applications/$id/status', body: {'status': status})).map);

  Future<PropertyApplication> withdraw(int id) async =>
      PropertyApplication.fromJson((await _c.post('/property-applications/$id/withdraw')).map);
}
