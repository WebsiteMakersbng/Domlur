import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:latlong2/latlong.dart';

import '../core/api_client.dart';
import '../core/theme.dart';
import '../models/listing.dart';
import '../providers/providers.dart';
import '../widgets/common.dart';
import '../widgets/listing_map.dart';

// Same fallback used by webapp/src/pages/pm/PmListings.tsx when a locality
// has no coordinates of its own — keeps mobile-posted listings from ending
// up with no location at all.
const _bengaluruCenter = LatLng(12.9716, 77.5946);

class PostListingScreen extends ConsumerStatefulWidget {
  const PostListingScreen({super.key, this.editing});

  /// When set, the form opens pre-filled and submits via update() instead of
  /// create() — mirrors PmListings.tsx's editingId branch. Photo upload is
  /// hidden in this mode too, same as web: photos on an existing listing are
  /// managed separately (see PmListingsTab's Photos sheet), not re-submitted
  /// alongside a field edit.
  final Listing? editing;

  @override
  ConsumerState<PostListingScreen> createState() => _PostListingScreenState();
}

class _PostListingScreenState extends ConsumerState<PostListingScreen> {
  final _titleCtrl = TextEditingController();
  final _rentCtrl = TextEditingController();
  final _depositCtrl = TextEditingController();
  final _maintenanceCtrl = TextEditingController();
  final _descCtrl = TextEditingController();

  String _type = 'flatmate';
  int? _localityId;
  int _bhk = 2;
  String _furnishing = 'semi_furnished';
  bool _mealsIncluded = false;
  String _gender = 'any';
  int _spots = 1;
  DateTime? _availableFrom;
  LatLng? _location;

  /// PG sharing tiers: keyed by sharing count (1–6).
  /// Each entry holds a rent controller and a deposit controller.
  /// Only sharing levels that the PM has toggled on are present.
  final Map<int, ({TextEditingController rent, TextEditingController deposit})> _pgSharingTiers = {};

  // Tracked by slug, not id: a listing's own embedded amenities only carry
  // name/slug (see Amenity's doc comment in models/listing.dart) — the real
  // id only exists on amenitiesProvider's reference list. Resolved to ids
  // only at submit time, once that list has loaded.
  final _amenitySlugs = <String>{};
  final _photos = <XFile>[];
  bool _saving = false;

  bool get _isEditing => widget.editing != null;

  @override
  void initState() {
    super.initState();
    final l = widget.editing;
    if (l == null) return;
    _titleCtrl.text = l.title;
    _rentCtrl.text = '${l.rent}';
    _depositCtrl.text = l.deposit == null ? '' : '${l.deposit}';
    _maintenanceCtrl.text = '${l.maintenance}';
    _descCtrl.text = l.description ?? '';
    _type = l.type;
    _localityId = l.localityId;
    _bhk = l.bhk ?? 2;
    _furnishing = l.furnishing;
    _mealsIncluded = l.mealsIncluded ?? false;
    _gender = l.genderPreference;
    _spots = l.spots;
    _availableFrom = l.availableFrom == null ? null : DateTime.tryParse(l.availableFrom!);
    _location = l.hasCoordinates ? LatLng(l.lat!, l.lng!) : null;
    _amenitySlugs.addAll(l.amenities.map((a) => a.slug));

    // Pre-fill per-sharing pricing when editing a PG listing.
    if (l.type == 'pg') {
      for (final opt in l.pgSharingOptions) {
        _pgSharingTiers[opt.sharing] = (
          rent: TextEditingController(text: '${opt.rent}'),
          deposit: TextEditingController(text: opt.deposit != null ? '${opt.deposit}' : ''),
        );
      }
    }
  }

  @override
  void dispose() {
    _titleCtrl.dispose();
    _rentCtrl.dispose();
    _depositCtrl.dispose();
    _maintenanceCtrl.dispose();
    _descCtrl.dispose();
    for (final tier in _pgSharingTiers.values) {
      tier.rent.dispose();
      tier.deposit.dispose();
    }
    super.dispose();
  }

  /// Mirrors PmListings.tsx's selectLocality: default the pin to the
  /// locality's own coordinates the first time one is picked, so a
  /// mobile-posted listing doesn't end up with no location at all.
  void _selectLocality(int localityId, List<Locality> localities) {
    setState(() {
      _localityId = localityId;
      if (_location == null) {
        Locality? loc;
        for (final l in localities) {
          if (l.id == localityId) {
            loc = l;
            break;
          }
        }
        _location = (loc?.lat != null && loc?.lng != null) ? LatLng(loc!.lat!, loc.lng!) : _bengaluruCenter;
      }
    });
  }

  Future<void> _pickPhotos() async {
    final picked = await ImagePicker().pickMultiImage(imageQuality: 82, maxWidth: 1600);
    if (picked.isEmpty) return;
    setState(() => _photos.addAll(picked.take(12 - _photos.length)));
  }

  Future<void> _submit() async {
    if (_localityId == null) {
      showSnack(context, 'Pick a locality', error: true);
      return;
    }

    // For PG listings, pricing comes from the per-sharing tiers instead of
    // the single rent field. At least one tier must be configured.
    List<Map<String, dynamic>>? pgSharingPayload;
    int? rent;

    if (_type == 'pg') {
      if (_pgSharingTiers.isEmpty) {
        showSnack(context, 'Add at least one sharing option with rent', error: true);
        return;
      }
      final tiers = <Map<String, dynamic>>[];
      int minRent = 999999999;
      for (final entry in _pgSharingTiers.entries) {
        final tierRent = int.tryParse(entry.value.rent.text.trim());
        if (tierRent == null || tierRent <= 0) {
          showSnack(context, 'Enter a valid rent for ${entry.key}-sharing', error: true);
          return;
        }
        if (tierRent < minRent) minRent = tierRent;
        tiers.add({
          'sharing': entry.key,
          'rent': tierRent,
          'deposit': int.tryParse(entry.value.deposit.text.trim()),
        });
      }
      pgSharingPayload = tiers;
      rent = minRent;
    } else {
      rent = int.tryParse(_rentCtrl.text.trim());
      if (rent == null || rent <= 0) {
        showSnack(context, 'Enter a valid monthly rent', error: true);
        return;
      }
    }

    setState(() => _saving = true);
    try {
      final isShared = _type != 'flat';
      final availableFrom = _availableFrom == null ? null : DateFormat('yyyy-MM-dd').format(_availableFrom!);
      final amenityList = ref.read(amenitiesProvider).valueOrNull ?? const [];
      final amenityIds = [for (final a in amenityList) if (_amenitySlugs.contains(a.slug)) a.id];

      if (_isEditing) {
        await ref.read(listingsApiProvider).update(widget.editing!.id, {
          'type': _type,
          'locality_id': _localityId,
          'title': _titleCtrl.text.trim(),
          'description': _descCtrl.text.trim().isEmpty ? null : _descCtrl.text.trim(),
          'rent': rent,
          'deposit': _type == 'pg' ? null : int.tryParse(_depositCtrl.text.trim()),
          if (_type == 'pg') 'pg_sharing': pgSharingPayload,
          'maintenance': int.tryParse(_maintenanceCtrl.text.trim()) ?? 0,
          'bhk': _type == 'pg' ? null : _bhk,
          'furnishing': _furnishing,
          'meals_included': _type == 'pg' ? _mealsIncluded : null,
          'gender_preference': isShared ? _gender : null,
          'spots': isShared ? _spots : null,
          'available_from': availableFrom,
          'lat': _location?.latitude,
          'lng': _location?.longitude,
          'amenity_id': amenityIds,
        });
      } else {
        await ref.read(listingsApiProvider).create({
          'type': _type,
          'locality_id': _localityId,
          'title': _titleCtrl.text.trim().isEmpty ? null : _titleCtrl.text.trim(),
          'rent': rent,
          'deposit': _type == 'pg' ? null : int.tryParse(_depositCtrl.text.trim()),
          if (_type == 'pg') 'pg_sharing': pgSharingPayload,
          'maintenance': int.tryParse(_maintenanceCtrl.text.trim()) ?? 0,
          'bhk': _type == 'pg' ? null : _bhk,
          'furnishing': _furnishing,
          'meals_included': _type == 'pg' ? _mealsIncluded : null,
          'gender_preference': isShared ? _gender : null,
          'spots': isShared ? _spots : null,
          'available_from': availableFrom,
          'lat': _location?.latitude,
          'lng': _location?.longitude,
          'description': _descCtrl.text.trim(),
          'amenity_id': amenityIds,
        }, _photos.map((f) => f.path).toList());
      }

      ref.invalidate(myListingsProvider);
      ref.invalidate(pmListingsProvider);
      if (_isEditing) ref.invalidate(listingDetailProvider(widget.editing!.id));
      ref.read(feedProvider.notifier).load();
      ref.read(sessionProvider.notifier).refresh();

      if (!mounted) return;
      showSnack(context, _isEditing ? 'Listing updated.' : 'Your listing is live!');
      context.canPop() ? context.pop() : context.go('/');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!ref.watch(isSignedInProvider)) {
      return Scaffold(
        appBar: AppBar(title: const Text('Post a listing')),
        body: EmptyState(
          icon: Icons.add_home_outlined,
          title: 'Sign in to post',
          message: 'Listing your place on Domlur.com is completely free.',
          actionLabel: 'Sign in',
          onAction: () => context.push('/login'),
        ),
      );
    }

    final localities = ref.watch(localitiesProvider);
    final amenities = ref.watch(amenitiesProvider);
    final isShared = _type != 'flat';

    return Scaffold(
      appBar: AppBar(title: Text(_isEditing ? 'Edit listing' : 'Post a listing')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(20, 18, 20, 32),
        children: [
          if (!_isEditing) ...[
            Container(
              padding: const EdgeInsets.all(13),
              decoration: BoxDecoration(
                color: Brand.amberSoft,
                borderRadius: BorderRadius.circular(11),
              ),
              child: const Row(
                children: [
                  Icon(Icons.verified_user_outlined, size: 18, color: Brand.amberDark),
                  SizedBox(width: 10),
                  Expanded(
                    child: Text('Posting is free. No brokerage, ever.',
                        style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: Brand.charcoal)),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 24),
          ],

          const _Label('What are you listing?'),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final e in const {
                'flat': 'Entire Flat',
                'room': 'Private Room',
                'flatmate': 'Flatmate Wanted',
                'pg': 'PG',
              }.entries)
                _Choice(
                  label: e.value,
                  selected: _type == e.key,
                  onTap: () => setState(() => _type = e.key),
                ),
            ],
          ),
          const SizedBox(height: 24),

          const _Label('Locality'),
          localities.when(
            loading: () => const LinearProgressIndicator(color: Brand.amber, minHeight: 2),
            error: (_, _) => const Text('Could not load localities',
                style: TextStyle(fontSize: 13, color: Brand.danger)),
            data: (list) => DropdownButtonFormField<int>(
              initialValue: _localityId,
              isExpanded: true,
              hint: const Text('Choose a locality'),
              items: [
                for (final loc in list)
                  DropdownMenuItem(value: loc.id, child: Text(loc.name)),
              ],
              onChanged: (v) => v == null ? null : _selectLocality(v, list),
            ),
          ),
          const SizedBox(height: 24),

          const _Label('Title (optional — auto-generated if left blank)'),
          TextField(
            controller: _titleCtrl,
            decoration: const InputDecoration(hintText: 'e.g. Sunny 2BHK near tech park'),
          ),
          const SizedBox(height: 24),

          if (_type != 'pg') ...[
            const _Label('Configuration'),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final n in const [1, 2, 3, 4])
                  _Choice(label: '$n BHK', selected: _bhk == n, onTap: () => setState(() => _bhk = n)),
              ],
            ),
            const SizedBox(height: 24),
          ],

          if (_type == 'pg') ...[
            CheckboxListTile(
              value: _mealsIncluded,
              onChanged: (v) => setState(() => _mealsIncluded = v ?? false),
              title: const Text('Meals included', style: TextStyle(fontSize: 14, fontWeight: FontWeight.w600)),
              contentPadding: EdgeInsets.zero,
              controlAffinity: ListTileControlAffinity.leading,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(9),
                side: const BorderSide(color: Brand.hairline),
              ),
            ),
            const SizedBox(height: 24),
          ],

          // ── Pricing ───────────────────────────────────────────────────────
          // PG listings: per-sharing-tier pricing (1 sharing = private, up to 6).
          // All other types: single rent + deposit row.
          if (_type == 'pg') ...[ 
            const _Label('Sharing options & pricing'),
            const Text(
              'Tap a sharing level to add it. Enter rent (required) and deposit (optional) for each.',
              style: TextStyle(fontSize: 12.5, color: Brand.muted),
            ),
            const SizedBox(height: 10),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final n in const [1, 2, 3, 4, 5, 6])
                  _SharingToggleChip(
                    sharing: n,
                    active: _pgSharingTiers.containsKey(n),
                    onToggle: () {
                      setState(() {
                        if (_pgSharingTiers.containsKey(n)) {
                          _pgSharingTiers[n]!.rent.dispose();
                          _pgSharingTiers[n]!.deposit.dispose();
                          _pgSharingTiers.remove(n);
                        } else {
                          _pgSharingTiers[n] = (
                            rent: TextEditingController(),
                            deposit: TextEditingController(),
                          );
                        }
                      });
                    },
                  ),
              ],
            ),
            const SizedBox(height: 14),
            // Render an input row for each active sharing tier in ascending order.
            for (final n in _pgSharingTiers.keys.toList()..sort())
              Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    SizedBox(
                      width: 80,
                      child: Padding(
                        padding: const EdgeInsets.only(top: 14),
                        child: Text(
                          n == 1 ? '1 (Private)' : '$n Sharing',
                          style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: Brand.charcoalSoft),
                        ),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: TextField(
                        controller: _pgSharingTiers[n]!.rent,
                        keyboardType: TextInputType.number,
                        inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                        decoration: const InputDecoration(labelText: 'Rent *', prefixText: '₹ '),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: TextField(
                        controller: _pgSharingTiers[n]!.deposit,
                        keyboardType: TextInputType.number,
                        inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                        decoration: const InputDecoration(labelText: 'Deposit', prefixText: '₹ '),
                      ),
                    ),
                  ],
                ),
              ),
          ] else ...[
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const _Label('Monthly rent *'),
                      TextField(
                        controller: _rentCtrl,
                        keyboardType: TextInputType.number,
                        inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                        decoration: const InputDecoration(prefixText: '₹ ', hintText: '18000'),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const _Label('Deposit'),
                      TextField(
                        controller: _depositCtrl,
                        keyboardType: TextInputType.number,
                        inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                        decoration: const InputDecoration(prefixText: '₹ ', hintText: '50000'),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ],
          const SizedBox(height: 20),


          const _Label('Monthly maintenance'),
          TextField(
            controller: _maintenanceCtrl,
            keyboardType: TextInputType.number,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: const InputDecoration(prefixText: '₹ ', hintText: '0'),
          ),
          const SizedBox(height: 24),

          const _Label('Furnishing'),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final e in const {
                'furnished': 'Furnished',
                'semi_furnished': 'Semi Furnished',
                'unfurnished': 'Unfurnished',
              }.entries)
                _Choice(
                  label: e.value,
                  selected: _furnishing == e.key,
                  onTap: () => setState(() => _furnishing = e.key),
                ),
            ],
          ),
          const SizedBox(height: 24),

          const _Label('Available from'),
          InkWell(
            onTap: () async {
              final picked = await showDatePicker(
                context: context,
                initialDate: _availableFrom ?? DateTime.now(),
                firstDate: DateTime.now(),
                lastDate: DateTime.now().add(const Duration(days: 365)),
              );
              if (picked != null) setState(() => _availableFrom = picked);
            },
            borderRadius: BorderRadius.circular(10),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
              decoration: BoxDecoration(
                border: Border.all(color: Brand.hairline),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Row(
                children: [
                  const Icon(Icons.calendar_today_outlined, size: 17, color: Brand.muted),
                  const SizedBox(width: 10),
                  Text(
                    _availableFrom == null ? 'Immediately' : DateFormat('d MMM yyyy').format(_availableFrom!),
                    style: TextStyle(
                      fontSize: 14,
                      fontWeight: _availableFrom == null ? FontWeight.w500 : FontWeight.w700,
                      color: _availableFrom == null ? Brand.muted : Brand.ink,
                    ),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 24),

          if (_location != null) ...[
            const _Label('Location'),
            const Text(
              'We placed the pin using your locality — tap the map to fine-tune it.',
              style: TextStyle(fontSize: 12.5, color: Brand.muted),
            ),
            const SizedBox(height: 8),
            LocationPickerMap(
              center: _location!,
              onChanged: (p) => setState(() => _location = p),
            ),
            const SizedBox(height: 24),
          ],

          if (isShared) ...[
            const _Label('Preferred for'),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final e in const {'any': 'Anyone', 'male': 'Male', 'female': 'Female'}.entries)
                  _Choice(
                    label: e.value,
                    selected: _gender == e.key,
                    onTap: () => setState(() => _gender = e.key),
                  ),
              ],
            ),
            const SizedBox(height: 24),
            const _Label('Open spots'),
            Wrap(
              spacing: 8,
              children: [
                for (final n in const [1, 2, 3])
                  _Choice(label: '$n', selected: _spots == n, onTap: () => setState(() => _spots = n)),
              ],
            ),
            const SizedBox(height: 24),
          ],
          // Amenities are create-only — ListingController::update() doesn't
          const _Label('Amenities'),
          amenities.when(
            loading: () => const SizedBox(height: 20),
            error: (_, _) => const SizedBox.shrink(),
            data: (list) => Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final a in list)
                  _Choice(
                    label: a.name,
                    selected: _amenitySlugs.contains(a.slug),
                    onTap: () => setState(() {
                      _amenitySlugs.contains(a.slug) ? _amenitySlugs.remove(a.slug) : _amenitySlugs.add(a.slug);
                    }),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 24),
          const _Label('Description'),
          TextField(
            controller: _descCtrl,
            maxLines: 4,
            decoration: const InputDecoration(
              hintText: 'Tell people about the place, the household and the neighbourhood…',
            ),
          ),

          if (!_isEditing) ...[
          const SizedBox(height: 24),
          _Label('Photos  (${_photos.length}/12)'),
          const SizedBox(height: 4),
          SizedBox(
            height: 96,
            child: ListView(
              scrollDirection: Axis.horizontal,
              children: [
                InkWell(
                  onTap: _photos.length >= 12 ? null : _pickPhotos,
                  borderRadius: BorderRadius.circular(11),
                  child: Container(
                    width: 96,
                    decoration: BoxDecoration(
                      color: Brand.surface,
                      border: Border.all(color: Brand.hairline),
                      borderRadius: BorderRadius.circular(11),
                    ),
                    child: const Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Icon(Icons.add_a_photo_outlined, size: 22, color: Brand.muted),
                        SizedBox(height: 6),
                        Text('Add', style: TextStyle(fontSize: 12, color: Brand.muted)),
                      ],
                    ),
                  ),
                ),
                for (var i = 0; i < _photos.length; i++)
                  Padding(
                    padding: const EdgeInsets.only(left: 10),
                    child: Stack(
                      children: [
                        ClipRRect(
                          borderRadius: BorderRadius.circular(11),
                          child: Image.file(File(_photos[i].path),
                              width: 96, height: 96, fit: BoxFit.cover),
                        ),
                        Positioned(
                          top: 2,
                          right: 2,
                          child: InkWell(
                            onTap: () => setState(() => _photos.removeAt(i)),
                            child: Container(
                              padding: const EdgeInsets.all(3),
                              decoration: BoxDecoration(
                                color: Colors.black.withValues(alpha: 0.6),
                                shape: BoxShape.circle,
                              ),
                              child: const Icon(Icons.close, size: 14, color: Colors.white),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
          ],

          const SizedBox(height: 30),
          ElevatedButton(
            onPressed: _saving ? null : _submit,
            child: _saving
                ? const SizedBox(
                    width: 20, height: 20,
                    child: CircularProgressIndicator(strokeWidth: 2.4, color: Brand.charcoal))
                : Text(_isEditing ? 'Save changes' : 'Publish listing'),
          ),
        ],
      ),
    );
  }
}

class _Label extends StatelessWidget {
  const _Label(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 9),
      child: Text(text,
          style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w700, color: Brand.charcoalSoft)),
    );
  }
}

class _Choice extends StatelessWidget {
  const _Choice({required this.label, required this.selected, required this.onTap});

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(9),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
        decoration: BoxDecoration(
          color: selected ? Brand.amberSoft : Brand.surface,
          border: Border.all(color: selected ? Brand.amber : Brand.hairline, width: selected ? 1.4 : 1),
          borderRadius: BorderRadius.circular(9),
        ),
        child: Text(
          label,
          style: TextStyle(
            fontSize: 13,
            fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
            color: selected ? Brand.charcoal : Brand.charcoalSoft,
          ),
        ),
      ),
    );
  }
}

/// Toggle chip for selecting a PG sharing tier (1–6).
/// Shows the sharing number and a check icon when active.
class _SharingToggleChip extends StatelessWidget {
  const _SharingToggleChip({required this.sharing, required this.active, required this.onToggle});

  final int sharing;
  final bool active;
  final VoidCallback onToggle;

  String get _label => sharing == 1 ? '1 (Private)' : '$sharing Sharing';

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onToggle,
      borderRadius: BorderRadius.circular(9),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
        decoration: BoxDecoration(
          color: active ? Brand.amberSoft : Brand.surface,
          border: Border.all(
            color: active ? Brand.amber : Brand.hairline,
            width: active ? 1.4 : 1,
          ),
          borderRadius: BorderRadius.circular(9),
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (active) ...[
              const Icon(Icons.check_circle_rounded, size: 15, color: Brand.amberDark),
              const SizedBox(width: 5),
            ],
            Text(
              _label,
              style: TextStyle(
                fontSize: 13,
                fontWeight: active ? FontWeight.w700 : FontWeight.w500,
                color: active ? Brand.charcoal : Brand.charcoalSoft,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
