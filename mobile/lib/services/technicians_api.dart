import '../core/api_client.dart';
import '../models/technician.dart';

/// Mirrors webapp/src/api/technicians.ts.
class TechniciansApi {
  const TechniciansApi._();
  static const instance = TechniciansApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<Technician>> list() async {
    final r = await _c.get('/technicians');
    return r.list.map(Technician.fromJson).toList();
  }

  /// A plain string list, not the usual list-of-objects shape — use r.data
  /// directly rather than ApiResult.list, which casts to a string-keyed map
  /// and would throw on this endpoint.
  Future<List<String>> types() async {
    final r = await _c.get('/technicians/types');
    return (r.data as List).cast<String>();
  }

  /// Creates a real login for the technician — they sign in with this email
  /// and password directly, same as any other account.
  Future<Technician> create({
    required String name,
    required String phone,
    required String email,
    required String password,
    required String type,
  }) async =>
      Technician.fromJson((await _c.post('/technicians', body: {
        'name': name,
        'phone': phone,
        'email': email,
        'password': password,
        'password_confirmation': password,
        'type': type,
      })).map);

  Future<Technician> updateStatus(int id, String status) async =>
      Technician.fromJson((await _c.put('/technicians/$id/status', body: {'status': status})).map);
}
