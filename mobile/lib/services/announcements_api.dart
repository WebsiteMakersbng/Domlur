import '../core/api_client.dart';
import '../models/announcement.dart';

/// Mirrors webapp/src/api/announcements.ts. Tenant sees their own feed (their
/// PM's broadcasts + anything scoped to their listing); PM composes/manages.
class AnnouncementsApi {
  const AnnouncementsApi._();
  static const instance = AnnouncementsApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<Announcement>> list() async {
    final r = await _c.get('/announcements');
    return r.list.map(Announcement.fromJson).toList();
  }

  Future<Announcement> create({required String title, required String body, String? type, int? listingId}) async =>
      Announcement.fromJson((await _c.post('/announcements', body: {
        'title': title,
        'body': body,
        'type': type,
        'listing_id': listingId,
      })).map);

  Future<Announcement> update(int id, {String? title, String? body, String? type}) async =>
      Announcement.fromJson((await _c.put('/announcements/$id', body: {
        'title': title,
        'body': body,
        'type': type,
      })).map);

  Future<void> remove(int id) => _c.delete('/announcements/$id');
}
