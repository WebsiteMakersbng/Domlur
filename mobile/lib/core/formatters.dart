import 'package:intl/intl.dart';

/// Indian-format currency: ₹1,25,000 rather than ₹125,000.
final _inr = NumberFormat.currency(locale: 'en_IN', symbol: '₹', decimalDigits: 0);

String money(num? v) => v == null ? '~' : _inr.format(v);

/// Compact rent for tight spaces: ₹12.5K, ₹1.2L.
String moneyShort(num? v) {
  if (v == null) return '~';
  if (v >= 10000000) return '₹${(v / 10000000).toStringAsFixed(1)}Cr';
  if (v >= 100000) return '₹${(v / 100000).toStringAsFixed(1)}L';
  if (v >= 1000) {
    final k = v / 1000;
    return '₹${k == k.roundToDouble() ? k.toStringAsFixed(0) : k.toStringAsFixed(1)}K';
  }
  return '₹$v';
}

String dateLabel(String? iso) {
  if (iso == null || iso.isEmpty) return 'Immediately';
  final d = DateTime.tryParse(iso);
  if (d == null) return iso;

  final now = DateTime.now();
  final days = d.difference(DateTime(now.year, now.month, now.day)).inDays;
  if (days <= 0) return 'Immediately';
  if (days == 1) return 'Tomorrow';
  if (days < 30) return 'In $days days';
  return DateFormat('d MMM yyyy').format(d);
}

/// Plain calendar date for a past timestamp (posted/submitted/created at) —
/// deliberately separate from dateLabel(), which reads a *future*-oriented
/// field ("available from") and returns "Immediately" for anything already
/// past. Using dateLabel() on a created_at would print "Immediately" for
/// every single row.
String shortDate(String? iso) {
  if (iso == null || iso.isEmpty) return '';
  final d = DateTime.tryParse(iso);
  if (d == null) return iso;
  return DateFormat('d MMM yyyy').format(d);
}

/// Same as shortDate but with a time component, for timestamps where the
/// hour matters (a scheduled visit, a preferred slot).
String shortDateTime(String? iso) {
  if (iso == null || iso.isEmpty) return '';
  final d = DateTime.tryParse(iso);
  if (d == null) return iso;
  return DateFormat('d MMM, h:mm a').format(d);
}

String labelFor(String? raw) {
  if (raw == null || raw.isEmpty) return '';
  return raw
      .split('_')
      .map((w) => w.isEmpty ? w : '${w[0].toUpperCase()}${w.substring(1)}')
      .join(' ');
}
