import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../core/theme.dart';
import '../models/listing.dart';

/// Feed card. Mirrors the information FlatX shows, plus the total move-in
/// cost — the number renters actually care about and have to compute
/// themselves everywhere else.
class ListingCard extends StatelessWidget {
  const ListingCard({
    super.key,
    required this.listing,
    this.onTap,
    this.onFavorite,
    this.compact = false,
  });

  final Listing listing;
  final VoidCallback? onTap;
  final VoidCallback? onFavorite;

  /// Shorter variant for the fixed-height horizontal carousel: smaller photo,
  /// tags capped to a single row, no poster footer. Sized to fit
  /// [compactHeight] whatever the content, so it can never overflow.
  final bool compact;

  /// Height a compact card is guaranteed to fit within.
  /// Content measures ~304px; the surplus absorbs modest text scaling.
  static const compactHeight = 330.0;

  @override
  Widget build(BuildContext context) {
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            _Gallery(
              listing: listing,
              onFavorite: onFavorite,
              height: compact ? 150 : 200,
            ),
            Padding(
              padding: EdgeInsets.fromLTRB(14, compact ? 10 : 12, 14, compact ? 12 : 14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  _TypeRow(listing: listing),
                  SizedBox(height: compact ? 6 : 8),
                  Text(
                    listing.headline,
                    style: Theme.of(context).textTheme.titleMedium,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                  SizedBox(height: compact ? 10 : 12),
                  _PriceRow(listing: listing),
                  _PgSharingRow(listing: listing),
                  if (listing.tags.isNotEmpty) ...[
                    SizedBox(height: compact ? 10 : 12),
                    _Tags(tags: listing.tags, singleRow: compact),
                  ],
                  if (!compact) ...[
                    const SizedBox(height: 12),
                    const Divider(height: 1),
                    const SizedBox(height: 10),
                    _PosterRow(listing: listing),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Gallery extends StatefulWidget {
  const _Gallery({required this.listing, this.onFavorite, this.height = 200});

  final Listing listing;
  final VoidCallback? onFavorite;
  final double height;

  @override
  State<_Gallery> createState() => _GalleryState();
}

class _GalleryState extends State<_Gallery> {
  final _controller = PageController();
  int _index = 0;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final photos = widget.listing.photos;

    return SizedBox(
      height: widget.height,
      width: double.infinity,
      child: Stack(
        fit: StackFit.expand,
        children: [
          if (photos.isEmpty)
            Container(
              color: Brand.canvas,
              child: const Icon(Icons.apartment, size: 48, color: Brand.hairline),
            )
          else
            PageView.builder(
              controller: _controller,
              itemCount: photos.length,
              onPageChanged: (i) => setState(() => _index = i),
              itemBuilder: (_, i) => CachedNetworkImage(
                imageUrl: photos[i],
                fit: BoxFit.cover,
                placeholder: (_, _) => Container(color: Brand.canvas),
                errorWidget: (_, _, _) => Container(
                  color: Brand.canvas,
                  child: const Icon(Icons.image_not_supported_outlined, color: Brand.hairline),
                ),
              ),
            ),

          // Keeps the white overlays readable over bright photos.
          Positioned(
            top: 0,
            left: 0,
            right: 0,
            height: 64,
            child: DecoratedBox(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [Colors.black.withValues(alpha: 0.32), Colors.transparent],
                ),
              ),
            ),
          ),

          Positioned(
            top: 10,
            left: 12,
            child: _Pill(
              label: widget.listing.typeLabel,
              color: Brand.typeColor(widget.listing.type),
            ),
          ),

          Positioned(
            top: 6,
            right: 6,
            child: IconButton(
              onPressed: widget.onFavorite,
              iconSize: 22,
              style: IconButton.styleFrom(
                backgroundColor: Colors.white.withValues(alpha: 0.92),
                minimumSize: const Size(36, 36),
                padding: EdgeInsets.zero,
              ),
              icon: Icon(
                widget.listing.isFavorite ? Icons.favorite : Icons.favorite_border,
                color: widget.listing.isFavorite ? Brand.danger : Brand.charcoalSoft,
              ),
            ),
          ),

          if (photos.length > 1)
            Positioned(
              bottom: 10,
              right: 12,
              child: _Pill(
                label: '${_index + 1}/${photos.length}',
                color: Colors.black.withValues(alpha: 0.6),
              ),
            ),
        ],
      ),
    );
  }
}

class _Pill extends StatelessWidget {
  const _Pill({required this.label, required this.color});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(20)),
      child: Text(
        label,
        style: const TextStyle(color: Colors.white, fontSize: 11.5, fontWeight: FontWeight.w700),
      ),
    );
  }
}

class _TypeRow extends StatelessWidget {
  const _TypeRow({required this.listing});

  final Listing listing;

  @override
  Widget build(BuildContext context) {
    final bumped = listing.recencyLabel.startsWith('Bumped');
    return Row(
      children: [
        if (bumped) ...[
          const Icon(Icons.trending_up, size: 13, color: Brand.success),
          const SizedBox(width: 4),
        ],
        Expanded(
          child: Text(
            listing.recencyLabel,
            style: TextStyle(
              fontSize: 11.5,
              color: bumped ? Brand.success : Brand.muted,
              fontWeight: bumped ? FontWeight.w600 : FontWeight.w400,
            ),
          ),
        ),
        if (listing.views > 100)
          Text('${listing.views} views', style: const TextStyle(fontSize: 11, color: Brand.muted)),
      ],
    );
  }
}

class _PriceRow extends StatelessWidget {
  const _PriceRow({required this.listing});

  final Listing listing;

  @override
  Widget build(BuildContext context) {
    final isPg = listing.type == 'pg' && listing.pgSharingOptions.isNotEmpty;
    // Rent and deposit are Flexible and scale down rather than overflow:
    // a premium listing can run to six figures on a narrow phone.
    return Row(
      crossAxisAlignment: CrossAxisAlignment.end,
      children: [
        Flexible(
          flex: 5,
          child: _PriceCell(
            label: isPg ? 'Starts from' : 'Rent',
            value: money(listing.rent),
            emphasis: true,
          ),
        ),
        Container(
          width: 1,
          height: 32,
          color: Brand.hairline,
          margin: const EdgeInsets.symmetric(horizontal: 10),
        ),
        Flexible(
          flex: 5,
          child: _PriceCell(
            label: isPg ? 'Deposit (from)' : 'Deposit',
            value: listing.depositIsEstimated ? '~${money(listing.typicalDeposit)}' : money(listing.typicalDeposit),
          ),
        ),
        const SizedBox(width: 10),
        // Our transparency edge: no mental arithmetic at the door.
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 6),
          decoration: BoxDecoration(
            color: Brand.amberSoft,
            borderRadius: BorderRadius.circular(8),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Total to move in',
                style: TextStyle(fontSize: 10, fontWeight: FontWeight.w600, color: Brand.amberDark.withValues(alpha: 0.8)),
              ),
              const SizedBox(height: 2),
              Text(
                money(listing.rent + listing.typicalDeposit + listing.maintenance),
                style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w800, color: Brand.amberDark),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _PgSharingRow extends StatelessWidget {
  const _PgSharingRow({required this.listing});

  final Listing listing;

  @override
  Widget build(BuildContext context) {
    if (listing.type != 'pg' || listing.pgSharingOptions.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.only(top: 12),
      child: Wrap(
        spacing: 6,
        runSpacing: 6,
        children: [
          for (final opt in listing.pgSharingOptions)
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
              decoration: BoxDecoration(
                color: Brand.surface,
                border: Border.all(color: Brand.hairline),
                borderRadius: BorderRadius.circular(6),
              ),
              child: Text(
                '${opt.sharing == 1 ? "Private" : "${opt.sharing} Sharing"}: ${money(opt.rent)}${opt.deposit != null && opt.deposit! > 0 ? " (Dep: ${money(opt.deposit!)})" : ""}',
                style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: Brand.charcoalSoft),
              ),
            ),
        ],
      ),
    );
  }
}

class _PriceCell extends StatelessWidget {
  const _PriceCell({required this.label, required this.value, this.emphasis = false});

  final String label;
  final String value;
  final bool emphasis;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(label, style: const TextStyle(fontSize: 10.5, color: Brand.muted, fontWeight: FontWeight.w600)),
        const SizedBox(height: 2),
        // Shrink the figure to fit instead of overflowing the card.
        FittedBox(
          fit: BoxFit.scaleDown,
          alignment: Alignment.centerLeft,
          child: Text(
            value,
            maxLines: 1,
            softWrap: false,
            style: TextStyle(
              fontSize: emphasis ? 19 : 15,
              fontWeight: emphasis ? FontWeight.w800 : FontWeight.w600,
              color: emphasis ? Brand.ink : Brand.charcoalSoft,
            ),
          ),
        ),
      ],
    );
  }
}

class _Tags extends StatelessWidget {
  const _Tags({required this.tags, this.singleRow = false});

  final List<String> tags;

  /// Clip to one row instead of wrapping — keeps fixed-height cards honest.
  final bool singleRow;

  @override
  Widget build(BuildContext context) {
    final maxVisible = singleRow ? 2 : 4;
    final visible = tags.take(maxVisible).toList();
    final extra = tags.length - visible.length;

    final chips = <Widget>[
      for (final t in visible) _TagChip(label: t),
      if (extra > 0) _TagChip(label: '+$extra', muted: true),
    ];

    if (!singleRow) {
      return Wrap(spacing: 6, runSpacing: 6, children: chips);
    }

    return SizedBox(
      height: 26,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        physics: const NeverScrollableScrollPhysics(),
        itemCount: chips.length,
        separatorBuilder: (_, _) => const SizedBox(width: 6),
        itemBuilder: (_, i) => chips[i],
      ),
    );
  }
}

class _TagChip extends StatelessWidget {
  const _TagChip({required this.label, this.muted = false});

  final String label;
  final bool muted;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        color: muted ? Brand.canvas : Brand.surface,
        border: Border.all(color: Brand.hairline),
        borderRadius: BorderRadius.circular(7),
      ),
      child: Text(
        label,
        style: TextStyle(
          fontSize: 11.5,
          fontWeight: FontWeight.w600,
          color: muted ? Brand.muted : Brand.charcoalSoft,
        ),
      ),
    );
  }
}

class _PosterRow extends StatelessWidget {
  const _PosterRow({required this.listing});

  final Listing listing;

  @override
  Widget build(BuildContext context) {
    final p = listing.poster;
    return Row(
      children: [
        CircleAvatar(
          radius: 12,
          backgroundColor: Brand.amberSoft,
          child: Text(
            p.initial,
            style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: Brand.charcoal),
          ),
        ),
        const SizedBox(width: 8),
        Flexible(
          child: Text(
            p.name?.isNotEmpty == true ? p.name! : (p.maskedName ?? 'Domlur.com owner'),
            style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600, color: Brand.charcoalSoft),
            overflow: TextOverflow.ellipsis,
          ),
        ),
        const Spacer(),
        Text(
          listing.type == 'flat' ? 'Owner' : 'Current tenant',
          style: const TextStyle(fontSize: 11, color: Brand.muted),
        ),
      ],
    );
  }
}
