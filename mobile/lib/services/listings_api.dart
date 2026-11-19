import 'package:dio/dio.dart';

import '../core/api_client.dart';
import '../models/listing.dart';

/// Mirrors webapp/src/api/listings.ts's ListingFilters exactly — same field
/// names, same param mapping to the real /listings query string.
class ListingFilters {
  const ListingFilters({
    this.types = const [],
    this.bhks = const [],
    this.localityIds = const [],
    this.amenities = const [],
    this.furnishing = const [],
    this.rentMin,
    this.rentMax,
    this.depositMin,
    this.depositMax,
    this.gender,
    this.q,
    this.sort = 'relevance',
  });

  final List<String> types;
  final List<int> bhks;
  final List<int> localityIds;
  final List<String> amenities;
  final List<String> furnishing;
  final int? rentMin;
  final int? rentMax;
  final int? depositMin;
  final int? depositMax;
  final String? gender;
  final String? q;
  final String sort;

  int get activeCount =>
      types.length +
      bhks.length +
      localityIds.length +
      amenities.length +
      furnishing.length +
      (rentMin != null || rentMax != null ? 1 : 0) +
      (depositMin != null || depositMax != null ? 1 : 0) +
      (gender != null && gender != 'any' ? 1 : 0);

  bool get isEmpty => activeCount == 0 && (q == null || q!.isEmpty);

  ListingFilters copyWith({
    List<String>? types,
    List<int>? bhks,
    List<int>? localityIds,
    List<String>? amenities,
    List<String>? furnishing,
    int? rentMin,
    int? rentMax,
    int? depositMin,
    int? depositMax,
    String? gender,
    String? q,
    String? sort,
    bool clearRent = false,
    bool clearDeposit = false,
    bool clearGender = false,
    bool clearQuery = false,
  }) =>
      ListingFilters(
        types: types ?? this.types,
        bhks: bhks ?? this.bhks,
        localityIds: localityIds ?? this.localityIds,
        amenities: amenities ?? this.amenities,
        furnishing: furnishing ?? this.furnishing,
        rentMin: clearRent ? null : (rentMin ?? this.rentMin),
        rentMax: clearRent ? null : (rentMax ?? this.rentMax),
        depositMin: clearDeposit ? null : (depositMin ?? this.depositMin),
        depositMax: clearDeposit ? null : (depositMax ?? this.depositMax),
        gender: clearGender ? null : (gender ?? this.gender),
        q: clearQuery ? null : (q ?? this.q),
        sort: sort ?? this.sort,
      );

  /// Dedicated setters for the two range pairs, bypassing copyWith's usual
  /// `value ?? this.value` merge — that pattern can't tell "clear to null"
  /// apart from "not touching this field", which silently breaks a
  /// RangeSlider being dragged back down to its floor.
  ListingFilters withRentRange(int? min, int? max) => ListingFilters(
        types: types,
        bhks: bhks,
        localityIds: localityIds,
        amenities: amenities,
        furnishing: furnishing,
        rentMin: min,
        rentMax: max,
        depositMin: depositMin,
        depositMax: depositMax,
        gender: gender,
        q: q,
        sort: sort,
      );

  ListingFilters withDepositRange(int? min, int? max) => ListingFilters(
        types: types,
        bhks: bhks,
        localityIds: localityIds,
        amenities: amenities,
        furnishing: furnishing,
        rentMin: rentMin,
        rentMax: rentMax,
        depositMin: min,
        depositMax: max,
        gender: gender,
        q: q,
        sort: sort,
      );

  Map<String, dynamic> toQuery(int page, int perPage) => {
        'type': types,
        'bhk': bhks,
        'locality_id': localityIds,
        'amenity': amenities,
        'furnishing': furnishing,
        'rent_min': rentMin,
        'rent_max': rentMax,
        'deposit_min': depositMin,
        'deposit_max': depositMax,
        'gender': gender,
        'q': q,
        'sort': sort,
        'page': page,
        'per_page': perPage,
      };
}

class ListingPage {
  ListingPage({required this.listings, required this.total, required this.totalPages, required this.showing});

  final List<Listing> listings;
  final int total;
  final int totalPages;
  final String showing;
}

class ListingDetailResult {
  ListingDetailResult({required this.listing, required this.similar});

  final Listing listing;
  final List<Listing> similar;
}

class ListingsApi {
  const ListingsApi._();
  static const instance = ListingsApi._();

  ApiClient get _c => ApiClient.instance;

  Future<ListingPage> list(ListingFilters filters, {int page = 1, int perPage = 20}) async {
    final r = await _c.get('/listings', query: filters.toQuery(page, perPage));
    final meta = r.meta ?? const {};
    return ListingPage(
      listings: r.list.map(Listing.fromJson).toList(),
      total: meta['total'] as int? ?? 0,
      totalPages: meta['total_pages'] as int? ?? 1,
      showing: meta['showing'] as String? ?? '',
    );
  }

  /// Reviews are NOT embedded here — the real endpoint doesn't include them
  /// (confirmed against ListingController::show()). Fetch separately via
  /// ReviewsApi.list(reviewType: 'listing', listingId: id).
  Future<ListingDetailResult> get(int id) async {
    final r = await _c.get('/listings/$id');
    return ListingDetailResult(
      listing: Listing.fromJson((r.map['listing'] as Map).cast<String, dynamic>()),
      similar: (r.map['similar'] as List? ?? const [])
          .map((e) => Listing.fromJson((e as Map).cast<String, dynamic>()))
          .toList(),
    );
  }

  Future<List<Listing>> mine({bool archived = false}) async {
    final r = await _c.get('/me/listings', query: {'archived': archived});
    return r.list.map(Listing.fromJson).toList();
  }

  Future<Listing> create(Map<String, dynamic> fields, List<String> photoPaths) async {
    final form = FormData();
    fields.forEach((k, v) {
      if (v == null) return;
      if (v is List) {
        for (var i = 0; i < v.length; i++) {
          final item = v[i];
          if (item is Map) {
            item.forEach((subK, subV) {
              if (subV != null) {
                form.fields.add(MapEntry('$k[$i][$subK]', subV is bool ? (subV ? '1' : '0') : '$subV'));
              }
            });
          } else {
            form.fields.add(MapEntry('$k[]', item is bool ? (item ? '1' : '0') : '$item'));
          }
        }
      } else if (v is bool) {
        form.fields.add(MapEntry(k, v ? '1' : '0'));
      } else {
        form.fields.add(MapEntry(k, '$v'));
      }
    });
    for (final path in photoPaths) {
      form.files.add(MapEntry('photos[]', await MultipartFile.fromFile(path)));
    }
    final r = await _c.postMultipart('/listings', form);
    return Listing.fromJson((r.map['listing'] as Map).cast<String, dynamic>());
  }

  Future<Listing> update(int id, Map<String, dynamic> body) async {
    final r = await _c.put('/listings/$id', body: body);
    return Listing.fromJson((r.map['listing'] as Map).cast<String, dynamic>());
  }

  Future<void> delete(int id) => _c.delete('/listings/$id');
  Future<void> restore(int id) => _c.post('/listings/$id/restore');

  Future<List<ListingPhoto>> photos(int listingId) async {
    final r = await _c.get('/listings/$listingId/photos');
    return r.list.map(ListingPhoto.fromJson).toList();
  }

  Future<ListingPhoto> addPhoto(int listingId, String filePath) async {
    final form = FormData();
    form.files.add(MapEntry('photo', await MultipartFile.fromFile(filePath)));
    final r = await _c.postMultipart('/listings/$listingId/photos', form);
    return ListingPhoto.fromJson(r.map);
  }

  Future<void> removePhoto(int photoId) => _c.delete('/listing-photos/$photoId');

  Future<List<Locality>> localities({int cityId = 1, String? search}) async {
    final r = await _c.get('/localities', query: {'city_id': cityId, 'q': search});
    return r.list.map(Locality.fromJson).toList();
  }

  Future<List<Amenity>> amenities() async {
    final r = await _c.get('/amenities');
    return r.list.map(Amenity.fromJson).toList();
  }

  Future<List<City>> cities() async {
    final r = await _c.get('/cities');
    return r.list.map(City.fromJson).toList();
  }

  Future<List<Listing>> favorites() async {
    final r = await _c.get('/favorites');
    return r.list.map(Listing.fromJson).toList();
  }

  Future<void> addFavorite(int id) => _c.post('/favorites/$id');
  Future<void> removeFavorite(int id) => _c.delete('/favorites/$id');
}
