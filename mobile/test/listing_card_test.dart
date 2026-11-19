import 'package:flatx/core/theme.dart';
import 'package:flatx/models/listing.dart';
import 'package:flatx/widgets/listing_card.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

/// A listing with the worst-case content for layout: long locality name,
/// every tag populated, large numbers.
Listing _listing() => Listing(
      id: 1,
      type: 'flat',
      typeLabel: 'Flat Available',
      title: 'Flat Available in Parappana Agrahara',
      slug: 'flat-available-in-parappana-agrahara-1',
      headline: 'Flat Available in Parappana Agrahara',
      status: 'approved',
      locality: 'Parappana Agrahara',
      localityId: 1,
      city: 'Bengaluru',
      rent: 122500,
      deposit: 1125000,
      typicalDeposit: 1125000,
      depositIsEstimated: false,
      maintenance: 3000,
      moveInTotal: 1250500,
      bhk: 3,
      furnishing: 'furnished',
      furnishingLabel: 'Furnished',
      mealsIncluded: null,
      genderPreference: 'female',
      preferredTenant: null,
      spots: 2,
      availableFrom: null,
      photos: const [],
      photoCount: 0,
      amenities: const [],
      tags: const ['Female', 'Entire Flat', '3 BHK', 'Furnished', 'Wifi', 'Parking', 'AC'],
      postedAt: null,
      bumpedAt: '2026-08-23T00:00:00Z',
      recencyLabel: 'Bumped 12 hours ago',
      views: 304,
      poster: Poster(id: 1, name: 'Aditya Bhat', maskedName: 'Ad**'),
      isFavorite: false,
    );

// Use the real theme: the app's CardTheme sets margin to zero, which the
// default Material theme does not, and that changes the height budget.
Widget _host(Widget child) =>
    MaterialApp(theme: buildTheme(), home: Scaffold(body: child));

void main() {
  testWidgets('compact card fits inside compactHeight without overflowing', (tester) async {
    // The detail screen's "More in this locality" carousel is a fixed-height
    // horizontal list, so the compact card must fit exactly.
    await tester.pumpWidget(_host(
      SizedBox(
        height: ListingCard.compactHeight,
        width: 290,
        child: ListingCard(listing: _listing(), compact: true),
      ),
    ));

    expect(tester.takeException(), isNull);
  });

  testWidgets('compact card still shows price and headline', (tester) async {
    await tester.pumpWidget(_host(
      SizedBox(
        height: ListingCard.compactHeight,
        width: 290,
        child: ListingCard(listing: _listing(), compact: true),
      ),
    ));

    expect(find.text('Flat Available in Parappana Agrahara'), findsOneWidget);
    expect(find.text('₹1,22,500'), findsOneWidget);
  });

  testWidgets('full card renders with the poster footer', (tester) async {
    await tester.pumpWidget(_host(
      SingleChildScrollView(child: ListingCard(listing: _listing())),
    ));

    expect(tester.takeException(), isNull);
    expect(find.text('Aditya Bhat'), findsOneWidget);
    expect(find.text('Owner'), findsOneWidget);
  });
}
