import '../core/api_client.dart';

/// Parses a `{key: count}` aggregate defensively.
///
/// PHP can't distinguish an empty list from an empty map, so an aggregate with
/// no rows arrives as `[]` rather than `{}`. The API casts these to objects
/// now, but a bare `as Map` would still throw on any older deployment — and a
/// throw here takes down the whole Reports screen. Same class of bug that
/// wedged session restore via /me's notification_preferences.
Map<String, int> _countMap(dynamic raw) => switch (raw) {
      final Map m => {
          for (final e in m.entries) '${e.key}': (e.value as num?)?.toInt() ?? 0,
        },
      _ => const <String, int>{},
    };

class OccupancyReport {
  OccupancyReport({required this.totalListings, required this.activeLeases, required this.occupancyRate});

  final int totalListings;
  final int activeLeases;
  final double occupancyRate;

  factory OccupancyReport.fromJson(Map<String, dynamic> j) => OccupancyReport(
        totalListings: j['total_listings'] as int? ?? 0,
        activeLeases: j['active_leases'] as int? ?? 0,
        occupancyRate: (j['occupancy_rate'] as num?)?.toDouble() ?? 0,
      );
}

class MaintenanceReport {
  MaintenanceReport({
    required this.total,
    required this.byStatus,
    required this.byCategory,
    required this.byUrgency,
  });

  final int total;
  final Map<String, int> byStatus;
  final Map<String, int> byCategory;
  final Map<String, int> byUrgency;

  factory MaintenanceReport.fromJson(Map<String, dynamic> j) => MaintenanceReport(
        total: j['total'] as int? ?? 0,
        byStatus: _countMap(j['by_status']),
        byCategory: _countMap(j['by_category']),
        byUrgency: _countMap(j['by_urgency']),
      );
}

class PropertyPerformanceRow {
  PropertyPerformanceRow({
    required this.id,
    required this.title,
    required this.status,
    required this.views,
    required this.leadsCount,
    required this.applicationsCount,
    required this.reviewsCount,
  });

  final int id;
  final String title;
  final String status;
  final int views;
  final int leadsCount;
  final int applicationsCount;
  final int reviewsCount;

  /// Lets the sort control read a metric by name without a switch per call site.
  int metric(String key) => switch (key) {
        'leads_count' => leadsCount,
        'applications_count' => applicationsCount,
        'reviews_count' => reviewsCount,
        _ => views,
      };

  factory PropertyPerformanceRow.fromJson(Map<String, dynamic> j) => PropertyPerformanceRow(
        id: j['id'] as int? ?? 0,
        title: j['title'] as String? ?? '',
        status: j['status'] as String? ?? '',
        views: j['views'] as int? ?? 0,
        leadsCount: j['leads_count'] as int? ?? 0,
        applicationsCount: j['applications_count'] as int? ?? 0,
        reviewsCount: j['reviews_count'] as int? ?? 0,
      );
}

/// Mirrors webapp/src/api/pmReports.ts.
class PmReportsApi {
  const PmReportsApi._();
  static const instance = PmReportsApi._();

  ApiClient get _c => ApiClient.instance;

  Future<OccupancyReport> occupancy() async =>
      OccupancyReport.fromJson((await _c.get('/pm/reports/occupancy')).map);

  Future<MaintenanceReport> maintenance() async =>
      MaintenanceReport.fromJson((await _c.get('/pm/reports/maintenance')).map);

  Future<List<PropertyPerformanceRow>> propertyPerformance() async {
    final r = await _c.get('/pm/reports/property-performance');
    return r.list.map(PropertyPerformanceRow.fromJson).toList();
  }
}
