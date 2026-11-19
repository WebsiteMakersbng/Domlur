import '../core/api_client.dart';
import '../models/notification.dart';

/// Mirrors webapp/src/api/notifications.ts.
class NotificationsApi {
  const NotificationsApi._();
  static const instance = NotificationsApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<AppNotification>> list() async {
    final r = await _c.get('/notifications');
    return r.list.map(AppNotification.fromJson).toList();
  }

  Future<void> markRead(int id) => _c.post('/notifications/$id/read');
}
