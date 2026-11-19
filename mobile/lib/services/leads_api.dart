import '../core/api_client.dart';
import '../models/lead.dart';

/// Mirrors webapp/src/api/leads.ts. `create()` is used both for the
/// "Express Interest" flow and the plain inquiry form on a listing.
class LeadsApi {
  const LeadsApi._();
  static const instance = LeadsApi._();

  ApiClient get _c => ApiClient.instance;

  Future<int> create({
    required int listingId,
    String? name,
    String? phone,
    String? message,
    String? preferredMoveDate,
    String? occupancy,
    String source = 'interest',
  }) async {
    final r = await _c.post('/leads', body: {
      'listing_id': listingId,
      'name': name,
      'phone': phone,
      'message': message,
      'preferred_move_date': preferredMoveDate,
      'occupancy': occupancy,
      'source': source,
    });
    return r.map['id'] as int;
  }

  /// PM's leads inbox, scoped to their own listings.
  Future<List<Lead>> list() async {
    final r = await _c.get('/leads');
    return r.list.map(Lead.fromJson).toList();
  }

  /// The signed-in user's own expressed interest, across all listings.
  Future<List<Lead>> mine() async {
    final r = await _c.get('/leads/mine');
    return r.list.map(Lead.fromJson).toList();
  }
}
