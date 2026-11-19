int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

int _toIntOr(dynamic v, int fallback) => _toInt(v) ?? fallback;

/// Mirrors webapp/src/api/announcements.ts's Announcement.
class Announcement {
  Announcement({
    required this.id,
    required this.listingId,
    required this.listingTitle,
    required this.title,
    required this.body,
    required this.type,
    required this.createdAt,
  });

  final int id;
  final int? listingId;
  final String? listingTitle;
  final String title;
  final String body;
  final String type;
  final String createdAt;

  bool get isEmergency => type == 'emergency';

  factory Announcement.fromJson(Map<String, dynamic> j) => Announcement(
        id: _toIntOr(j['id'], 0),
        listingId: _toInt(j['listing_id']),
        listingTitle: j['listing_title'] as String?,
        title: j['title'] as String? ?? '',
        body: j['body'] as String? ?? '',
        type: j['type'] as String? ?? 'notice',
        createdAt: j['created_at'] as String? ?? '',
      );
}
