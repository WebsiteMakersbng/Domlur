import 'package:flutter/material.dart';
import 'package:flutter_map/flutter_map.dart';
import 'package:latlong2/latlong.dart';

import '../core/theme.dart';

/// Mirrors webapp/src/components/ListingMap.tsx — same OpenStreetMap tiles
/// (no API key needed, unlike Google Maps), same zoom level and marker.
/// Read-only: shows one fixed pin, doesn't let the viewer drag it.
class ListingMap extends StatelessWidget {
  const ListingMap({super.key, required this.lat, required this.lng, required this.title});

  final double lat;
  final double lng;
  final String title;

  @override
  Widget build(BuildContext context) {
    final point = LatLng(lat, lng);
    return ClipRRect(
      borderRadius: BorderRadius.circular(16),
      child: SizedBox(
        height: 220,
        child: FlutterMap(
          options: MapOptions(
            initialCenter: point,
            initialZoom: 15,
            interactionOptions: const InteractionOptions(flags: InteractiveFlag.pinchZoom | InteractiveFlag.drag),
          ),
          children: [
            TileLayer(
              urlTemplate: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
              subdomains: const ['a', 'b', 'c'],
              userAgentPackageName: 'com.flatxhub.app',
            ),
            MarkerLayer(markers: [
              Marker(
                point: point,
                width: 40,
                height: 40,
                child: const Icon(Icons.location_on, color: Brand.danger, size: 40),
              ),
            ]),
          ],
        ),
      ),
    );
  }
}

/// Interactive variant for posting a listing — tap anywhere on the map to
/// move the pin. Used by post_listing_screen.dart's location picker.
class LocationPickerMap extends StatelessWidget {
  const LocationPickerMap({super.key, required this.center, required this.onChanged});

  final LatLng center;
  final ValueChanged<LatLng> onChanged;

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(16),
      child: SizedBox(
        height: 220,
        child: FlutterMap(
          options: MapOptions(
            initialCenter: center,
            initialZoom: 14,
            onTap: (_, point) => onChanged(point),
          ),
          children: [
            TileLayer(
              urlTemplate: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
              subdomains: const ['a', 'b', 'c'],
              userAgentPackageName: 'com.flatxhub.app',
            ),
            MarkerLayer(markers: [
              Marker(
                point: center,
                width: 40,
                height: 40,
                child: const Icon(Icons.location_on, color: Brand.danger, size: 40),
              ),
            ]),
          ],
        ),
      ),
    );
  }
}
