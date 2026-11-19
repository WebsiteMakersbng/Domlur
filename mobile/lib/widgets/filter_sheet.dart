import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/formatters.dart';
import '../core/theme.dart';
import '../providers/providers.dart';
import '../services/listings_api.dart';

void showFilterSheet(BuildContext context, WidgetRef ref) {
  showModalBottomSheet(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.white,
    shape: const RoundedRectangleBorder(
      borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
    ),
    builder: (_) => const FilterSheet(),
  );
}

class FilterSheet extends ConsumerStatefulWidget {
  const FilterSheet({super.key});

  @override
  ConsumerState<FilterSheet> createState() => _FilterSheetState();
}

class _FilterSheetState extends ConsumerState<FilterSheet> {
  late ListingFilters _draft;
  static const _rentCeiling = 100000.0;
  static const _depositCeiling = 300000.0;

  @override
  void initState() {
    super.initState();
    _draft = ref.read(filtersProvider);
  }

  void _apply() {
    ref.read(filtersProvider.notifier).state = _draft;
    Navigator.pop(context);
  }

  void _reset() => setState(() => _draft = const ListingFilters());

  @override
  Widget build(BuildContext context) {
    final localities = ref.watch(localitiesProvider);
    final amenities = ref.watch(amenitiesProvider);

    final rentStart = (_draft.rentMin ?? 0).toDouble();
    final rentEnd = (_draft.rentMax ?? _rentCeiling).toDouble();
    final depositStart = (_draft.depositMin ?? 0).toDouble();
    final depositEnd = (_draft.depositMax ?? _depositCeiling).toDouble();

    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.85,
      maxChildSize: 0.94,
      builder: (_, scrollController) => Column(
        children: [
          // grab handle
          Container(
            width: 40,
            height: 4,
            margin: const EdgeInsets.only(top: 10, bottom: 6),
            decoration: BoxDecoration(color: Brand.hairline, borderRadius: BorderRadius.circular(2)),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 6, 12, 6),
            child: Row(
              children: [
                const Expanded(
                  child: Text('Filters', style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800)),
                ),
                TextButton(onPressed: _reset, child: const Text('Reset')),
                IconButton(icon: const Icon(Icons.close), onPressed: () => Navigator.pop(context)),
              ],
            ),
          ),
          const Divider(height: 1),

          Expanded(
            child: ListView(
              controller: scrollController,
              padding: const EdgeInsets.fromLTRB(20, 18, 20, 24),
              children: [
                _Group(
                  title: 'Looking for',
                  child: Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      for (final e in const {
                        'flat': 'Entire Flat',
                        'room': 'Private Room',
                        'flatmate': 'Flatmate',
                        'pg': 'PG',
                      }.entries)
                        _Choice(
                          label: e.value,
                          selected: _draft.types.contains(e.key),
                          onTap: () => setState(() {
                            final next = [..._draft.types];
                            next.contains(e.key) ? next.remove(e.key) : next.add(e.key);
                            _draft = _draft.copyWith(types: next);
                          }),
                        ),
                    ],
                  ),
                ),

                _Group(
                  title: 'BHK',
                  child: Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      for (final n in const [1, 2, 3, 4])
                        _Choice(
                          label: '$n BHK',
                          selected: _draft.bhks.contains(n),
                          onTap: () => setState(() {
                            final next = [..._draft.bhks];
                            next.contains(n) ? next.remove(n) : next.add(n);
                            _draft = _draft.copyWith(bhks: next);
                          }),
                        ),
                    ],
                  ),
                ),

                _Group(
                  title: 'Monthly budget',
                  trailing: Text(
                    '${money(rentStart.round())} – ${rentEnd >= _rentCeiling ? "${money(_rentCeiling.round())}+" : money(rentEnd.round())}',
                    style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: Brand.charcoal),
                  ),
                  child: RangeSlider(
                    values: RangeValues(rentStart.clamp(0, _rentCeiling), rentEnd.clamp(0, _rentCeiling)),
                    min: 0,
                    max: _rentCeiling,
                    divisions: 40,
                    activeColor: Brand.amber,
                    inactiveColor: Brand.hairline,
                    labels: RangeLabels(moneyShort(rentStart.round()), moneyShort(rentEnd.round())),
                    onChanged: (v) => setState(() {
                      _draft = _draft.withRentRange(
                        v.start.round() == 0 ? null : v.start.round(),
                        v.end.round() >= _rentCeiling ? null : v.end.round(),
                      );
                    }),
                  ),
                ),

                _Group(
                  title: 'Deposit range',
                  trailing: Text(
                    '${money(depositStart.round())} – ${depositEnd >= _depositCeiling ? "${money(_depositCeiling.round())}+" : money(depositEnd.round())}',
                    style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: Brand.charcoal),
                  ),
                  child: RangeSlider(
                    values: RangeValues(depositStart.clamp(0, _depositCeiling), depositEnd.clamp(0, _depositCeiling)),
                    min: 0,
                    max: _depositCeiling,
                    divisions: 30,
                    activeColor: Brand.amber,
                    inactiveColor: Brand.hairline,
                    labels: RangeLabels(moneyShort(depositStart.round()), moneyShort(depositEnd.round())),
                    onChanged: (v) => setState(() {
                      _draft = _draft.withDepositRange(
                        v.start.round() == 0 ? null : v.start.round(),
                        v.end.round() >= _depositCeiling ? null : v.end.round(),
                      );
                    }),
                  ),
                ),

                _Group(
                  title: 'Furnishing',
                  child: Wrap(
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
                          selected: _draft.furnishing.contains(e.key),
                          onTap: () => setState(() {
                            final next = [..._draft.furnishing];
                            next.contains(e.key) ? next.remove(e.key) : next.add(e.key);
                            _draft = _draft.copyWith(furnishing: next);
                          }),
                        ),
                    ],
                  ),
                ),

                _Group(
                  title: 'Preferred for',
                  child: Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      for (final e in const {'any': 'Anyone', 'male': 'Male', 'female': 'Female'}.entries)
                        _Choice(
                          label: e.value,
                          selected: (_draft.gender ?? 'any') == e.key,
                          onTap: () => setState(() {
                            _draft = e.key == 'any'
                                ? _draft.copyWith(clearGender: true)
                                : _draft.copyWith(gender: e.key);
                          }),
                        ),
                    ],
                  ),
                ),

                _Group(
                  title: 'Localities',
                  child: localities.when(
                    loading: () => const Padding(
                      padding: EdgeInsets.symmetric(vertical: 10),
                      child: SizedBox(
                        height: 20,
                        width: 20,
                        child: CircularProgressIndicator(strokeWidth: 2, color: Brand.amber),
                      ),
                    ),
                    error: (_, _) => const Text('Could not load localities',
                        style: TextStyle(fontSize: 13, color: Brand.muted)),
                    data: (list) => Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        // Busiest localities first — that's the useful order.
                        for (final loc in list.take(18))
                          _Choice(
                            label: '${loc.name} (${loc.listingCount})',
                            selected: _draft.localityIds.contains(loc.id),
                            onTap: () => setState(() {
                              final next = [..._draft.localityIds];
                              next.contains(loc.id) ? next.remove(loc.id) : next.add(loc.id);
                              _draft = _draft.copyWith(localityIds: next);
                            }),
                          ),
                      ],
                    ),
                  ),
                ),

                _Group(
                  title: 'Amenities',
                  child: amenities.when(
                    loading: () => const SizedBox(height: 20),
                    error: (_, _) => const SizedBox.shrink(),
                    data: (list) => Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: [
                        for (final a in list)
                          _Choice(
                            label: a.name,
                            selected: _draft.amenities.contains(a.slug),
                            onTap: () => setState(() {
                              final next = [..._draft.amenities];
                              next.contains(a.slug) ? next.remove(a.slug) : next.add(a.slug);
                              _draft = _draft.copyWith(amenities: next);
                            }),
                          ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),

          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 10, 20, 12),
              child: ElevatedButton(
                onPressed: _apply,
                child: Text(_draft.activeCount == 0
                    ? 'Show all homes'
                    : 'Apply ${_draft.activeCount} filter${_draft.activeCount == 1 ? "" : "s"}'),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _Group extends StatelessWidget {
  const _Group({required this.title, required this.child, this.trailing});

  final String title;
  final Widget child;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 24),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(title, style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700)),
              ),
              ?trailing,
            ],
          ),
          const SizedBox(height: 12),
          child,
        ],
      ),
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
