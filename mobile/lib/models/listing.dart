int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

int _toIntOr(dynamic v, int fallback) => _toInt(v) ?? fallback;

double? _toDouble(dynamic v) {
  if (v == null) return null;
  if (v is double) return v;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString());
}

/// Reference data — mirrors webapp/src/types/models.ts field-for-field,
/// the authoritative shape already verified against the live API.
class City {
  City({required this.id, required this.name, required this.slug});

  final int id;
  final String name;
  final String slug;

  factory City.fromJson(Map<String, dynamic> j) => City(
        id: _toIntOr(j['id'], 0),
        name: j['name'] as String? ?? '',
        slug: j['slug'] as String? ?? '',
      );
}

class Locality {
  Locality({
    required this.id,
    required this.cityId,
    required this.name,
    required this.slug,
    required this.listingCount,
    this.lat,
    this.lng,
  });

  final int id;
  final int cityId;
  final String name;
  final String slug;
  final int listingCount;
  final double? lat;
  final double? lng;

  factory Locality.fromJson(Map<String, dynamic> j) => Locality(
        id: _toIntOr(j['id'], 0),
        cityId: _toIntOr(j['city_id'], 0),
        name: j['name'] as String? ?? '',
        slug: j['slug'] as String? ?? '',
        listingCount: _toIntOr(j['listing_count'], 0),
        lat: _toDouble(j['lat']),
        lng: _toDouble(j['lng']),
      );
}

class ListingPhoto {
  ListingPhoto({required this.id, required this.path});

  final int id;
  final String path;

  factory ListingPhoto.fromJson(Map<String, dynamic> j) => ListingPhoto(
        id: _toIntOr(j['id'], 0),
        path: j['path'] as String? ?? '',
      );
}

class Amenity {
  Amenity({required this.name, required this.slug, this.id = 0, this.icon});

  /// Only populated by /amenities — listing payloads embed name/slug/icon only.
  final int id;
  final String name;
  final String slug;
  final String? icon;

  factory Amenity.fromJson(Map<String, dynamic> j) => Amenity(
        id: _toIntOr(j['id'], 0),
        name: j['name'] as String? ?? '',
        slug: j['slug'] as String? ?? '',
        icon: j['icon'] as String?,
      );
}

class Poster {
  Poster({required this.id, required this.name, required this.maskedName});

  final int? id;
  final String? name;
  final String? maskedName;

  String get initial => (name == null || name!.isEmpty) ? '?' : name![0].toUpperCase();

  factory Poster.fromJson(Map<String, dynamic> j) => Poster(
        id: _toInt(j['id']),
        name: j['name'] as String?,
        maskedName: j['masked_name'] as String?,
      );
}

class Review {
  Review({
    required this.id,
    required this.reviewType,
    required this.authorName,
    required this.overallRating,
    this.dimensions,
    this.body,
    required this.createdAt,
  });

  final int id;
  final String reviewType;
  final String authorName;
  final int overallRating;
  final Map<String, int>? dimensions;
  final String? body;
  final String createdAt;

  factory Review.fromJson(Map<String, dynamic> j) => Review(
        id: _toIntOr(j['id'], 0),
        reviewType: j['review_type'] as String? ?? 'listing',
        authorName: j['author_name'] as String? ?? '',
        overallRating: _toIntOr(j['overall_rating'], 0),
        dimensions: (j['dimensions'] as Map?)?.cast<String, int>(),
        body: j['body'] as String?,
        createdAt: j['created_at'] as String? ?? '',
      );
}

/// A single sharing-tier price for a PG listing.
/// Mirrors the `pg_sharing_options` table row returned by the API.
class PgSharingOption {
  PgSharingOption({
    required this.sharing,
    required this.rent,
    this.deposit,
  });

  /// Number of occupants sharing one room (1 = private, 2 = two sharing, …, 6 = six sharing).
  final int sharing;

  /// Monthly rent for this sharing tier in Indian rupees.
  final int rent;

  /// Security deposit for this sharing tier. Null means the PM hasn't set one.
  final int? deposit;

  String get label => sharing == 1 ? '1 Sharing (Private)' : '$sharing Sharing';

  factory PgSharingOption.fromJson(Map<String, dynamic> j) => PgSharingOption(
        sharing: _toIntOr(j['sharing'], 1),
        rent: _toIntOr(j['rent'], 0),
        deposit: _toInt(j['deposit']),
      );

  Map<String, dynamic> toJson() => {
        'sharing': sharing,
        'rent': rent,
        if (deposit != null) 'deposit': deposit,
      };
}


class Listing {
  Listing({
    required this.id,
    required this.type,
    required this.typeLabel,
    required this.title,
    required this.slug,
    required this.headline,
    required this.status,
    required this.locality,
    required this.localityId,
    required this.city,
    required this.rent,
    required this.deposit,
    required this.typicalDeposit,
    required this.depositIsEstimated,
    required this.maintenance,
    required this.moveInTotal,
    required this.bhk,
    required this.furnishing,
    required this.furnishingLabel,
    required this.mealsIncluded,
    required this.genderPreference,
    required this.preferredTenant,
    required this.spots,
    required this.availableFrom,
    required this.photos,
    required this.photoCount,
    required this.amenities,
    required this.tags,
    required this.postedAt,
    required this.bumpedAt,
    required this.recencyLabel,
    required this.views,
    required this.poster,
    required this.isFavorite,
    this.description,
    this.lat,
    this.lng,
    this.metroDistance,
    this.busDistance,
    this.groceryDistance,
    this.hospitalDistance,
    this.pgSharingOptions = const [],
  });

  final int id;
  final String type;
  final String typeLabel;
  final String title;
  final String slug;
  final String headline;
  final String status;
  final String? locality;
  final int localityId;
  final String? city;

  final int rent;
  final int? deposit;
  final int typicalDeposit;
  final bool depositIsEstimated;
  final int maintenance;
  final int moveInTotal;

  final int? bhk;
  final String furnishing;
  final String furnishingLabel;
  final bool? mealsIncluded;
  final String genderPreference;
  final String? preferredTenant;
  final int spots;
  final String? availableFrom;

  final List<String> photos;
  final int photoCount;
  final List<Amenity> amenities;
  final List<String> tags;

  final String? postedAt;
  final String? bumpedAt;
  final String recencyLabel;
  final int views;
  final Poster poster;

  final bool isFavorite;

  final String? description;
  final double? lat;
  final double? lng;
  final double? metroDistance;
  final double? busDistance;
  final double? groceryDistance;
  final double? hospitalDistance;

  /// Per-sharing-tier pricing — only populated on the full detail response for PG listings.
  /// Empty list for all other listing types and for browse/card responses.
  final List<PgSharingOption> pgSharingOptions;

  bool get isShared => type != 'flat';
  bool get hasCoordinates => lat != null && lng != null;

  factory Listing.fromJson(Map<String, dynamic> j) {
    final parsedRent = _toIntOr(j['rent'], 0);
    final parsedDeposit = _toInt(j['deposit']);
    return Listing(
      id: _toIntOr(j['id'], 0),
      type: j['type'] as String? ?? 'flat',
      typeLabel: j['type_label'] as String? ?? '',
      title: j['title'] as String? ?? '',
      slug: j['slug'] as String? ?? '',
      headline: j['headline'] as String? ?? '',
      status: j['status'] as String? ?? 'approved',
      locality: j['locality'] as String?,
      localityId: _toIntOr(j['locality_id'], 0),
      city: j['city'] as String?,
      rent: parsedRent,
      deposit: parsedDeposit,
      typicalDeposit: _toIntOr(j['typical_deposit'], parsedRent * 3),
      depositIsEstimated: j['deposit_is_estimated'] as bool? ?? (parsedDeposit == null),
      maintenance: _toIntOr(j['maintenance'], 0),
      moveInTotal: _toIntOr(j['move_in_total'], 0),
      bhk: _toInt(j['bhk']),
      furnishing: j['furnishing'] as String? ?? '',
      furnishingLabel: j['furnishing_label'] as String? ?? '',
      mealsIncluded: j['meals_included'] as bool?,
      genderPreference: j['gender_preference'] as String? ?? 'any',
      preferredTenant: j['preferred_tenant'] as String?,
      spots: _toIntOr(j['spots'], 1),
      availableFrom: j['available_from'] as String?,
      photos: (j['photos'] as List? ?? const []).map((e) => e.toString()).toList(),
      photoCount: _toIntOr(j['photo_count'], 0),
      amenities: (j['amenities'] as List? ?? const [])
          .map((e) => Amenity.fromJson((e as Map).cast<String, dynamic>()))
          .toList(),
      tags: (j['tags'] as List? ?? const []).map((e) => e.toString()).toList(),
      postedAt: j['posted_at'] as String?,
      bumpedAt: j['bumped_at'] as String?,
      recencyLabel: j['recency_label'] as String? ?? '',
      views: _toIntOr(j['views'], 0),
      poster: Poster.fromJson((j['poster'] as Map?)?.cast<String, dynamic>() ?? const {}),
      isFavorite: j['is_favorite'] as bool? ?? false,
      description: j['description'] as String?,
      lat: _toDouble(j['lat']),
      lng: _toDouble(j['lng']),
      metroDistance: _toDouble(j['metro_distance']),
      busDistance: _toDouble(j['bus_distance']),
      groceryDistance: _toDouble(j['grocery_distance']),
      hospitalDistance: _toDouble(j['hospital_distance']),
      pgSharingOptions: (j['pg_sharing_options'] as List? ?? const [])
          .map((e) => PgSharingOption.fromJson((e as Map).cast<String, dynamic>()))
          .toList(),
    );
  }

  Listing copyWith({bool? isFavorite, List<PgSharingOption>? pgSharingOptions}) => Listing(
        id: id,
        type: type,
        typeLabel: typeLabel,
        title: title,
        slug: slug,
        headline: headline,
        status: status,
        locality: locality,
        localityId: localityId,
        city: city,
        rent: rent,
        deposit: deposit,
        typicalDeposit: typicalDeposit,
        depositIsEstimated: depositIsEstimated,
        maintenance: maintenance,
        moveInTotal: moveInTotal,
        bhk: bhk,
        furnishing: furnishing,
        furnishingLabel: furnishingLabel,
        mealsIncluded: mealsIncluded,
        genderPreference: genderPreference,
        preferredTenant: preferredTenant,
        spots: spots,
        availableFrom: availableFrom,
        photos: photos,
        photoCount: photoCount,
        amenities: amenities,
        tags: tags,
        postedAt: postedAt,
        bumpedAt: bumpedAt,
        recencyLabel: recencyLabel,
        views: views,
        poster: poster,
        isFavorite: isFavorite ?? this.isFavorite,
        description: description,
        lat: lat,
        lng: lng,
        metroDistance: metroDistance,
        busDistance: busDistance,
        groceryDistance: groceryDistance,
        hospitalDistance: hospitalDistance,
        pgSharingOptions: pgSharingOptions ?? this.pgSharingOptions,
      );
}
