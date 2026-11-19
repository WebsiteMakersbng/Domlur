import 'package:dio/dio.dart';

import '../core/api_client.dart';
import '../models/maintenance.dart';

/// Mirrors webapp/src/api/maintenanceTickets.ts. Shared by tenant (list/create
/// their own) and PM/technician (assign/accept/update) — the API scopes the
/// same endpoints by role, so one service covers both sides.
class MaintenanceApi {
  const MaintenanceApi._();
  static const instance = MaintenanceApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<MaintenanceTicket>> list() async {
    final r = await _c.get('/maintenance-tickets');
    return r.list.map(MaintenanceTicket.fromJson).toList();
  }

  Future<MaintenanceTicket> create({required String category, required String description, String urgency = 'medium'}) async =>
      MaintenanceTicket.fromJson((await _c.post('/maintenance-tickets', body: {
        'category': category,
        'description': description,
        'urgency': urgency,
      })).map);

  Future<MaintenanceTicket> assign(int id, int technicianId) async =>
      MaintenanceTicket.fromJson((await _c.post('/maintenance-tickets/$id/assign', body: {'technician_id': technicianId})).map);

  Future<MaintenanceTicket> accept(int id) async =>
      MaintenanceTicket.fromJson((await _c.post('/maintenance-tickets/$id/accept')).map);

  Future<MaintenanceTicket> update(int id, {String? status, String? technicianNotes}) async =>
      MaintenanceTicket.fromJson((await _c.put('/maintenance-tickets/$id', body: {
        'status': status,
        'technician_notes': technicianNotes,
      })).map);

  Future<void> addPhoto(int id, String filePath) async {
    final form = FormData();
    form.files.add(MapEntry('photo', await MultipartFile.fromFile(filePath)));
    await _c.postMultipart('/maintenance-tickets/$id/photos', form);
  }
}
