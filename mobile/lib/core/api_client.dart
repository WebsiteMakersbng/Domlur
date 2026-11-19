import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'config.dart';

/// Raw bytes fetched from a private-disk endpoint (KYC documents, lease/
/// listing documents, maintenance photos) — anything Laravel streams via
/// Storage::response() rather than the {ok,data} JSON envelope.
class BinaryResult {
  BinaryResult(this.bytes, {this.contentType, this.filename});

  final List<int> bytes;
  final String? contentType;
  final String? filename;
}

/// A failed API call, already carrying the server's machine-readable code
/// (e.g. `quota_exceeded`) so callers can branch without parsing strings.
class ApiException implements Exception {
  ApiException(this.code, this.message, {this.status, this.data});

  final String code;
  final String message;
  final int? status;
  final Map<String, dynamic>? data;

  bool get isAuth => code == 'unauthenticated';
  bool get isQuota => code == 'quota_exceeded';
  bool get isNetwork => code == 'network_error';

  @override
  String toString() => message;
}

/// Envelope returned by every endpoint: `{ok, data, message, meta}`.
class ApiResult {
  ApiResult(this.data, {this.meta, this.message, this.raw});

  final dynamic data;
  final Map<String, dynamic>? meta;
  final String? message;
  final Map<String, dynamic>? raw;

  List<Map<String, dynamic>> get list =>
      (data as List? ?? const []).cast<Map<String, dynamic>>();

  Map<String, dynamic> get map => (data as Map?)?.cast<String, dynamic>() ?? {};
}

class ApiClient {
  ApiClient._() {
    _dio = Dio(BaseOptions(
      baseUrl: AppConfig.apiBase,
      connectTimeout: const Duration(seconds: 12),
      receiveTimeout: const Duration(seconds: 20),
      // We read the envelope ourselves so non-2xx bodies still reach us.
      validateStatus: (_) => true,
      headers: {'Accept': 'application/json'},
    ));
  }

  static final ApiClient instance = ApiClient._();
  static const _tokenKey = 'flatxhub_token';
  static const _userKey = 'flatxhub_cached_user';

  late final Dio _dio;
  String? _token;

  String? get token => _token;
  bool get isSignedIn => _token != null;

  Future<void> loadToken() async {
    final prefs = await SharedPreferences.getInstance();
    _token = prefs.getString(_tokenKey);
  }

  Future<void> setToken(String? value) async {
    _token = value;
    final prefs = await SharedPreferences.getInstance();
    if (value == null) {
      await prefs.remove(_tokenKey);
    } else {
      await prefs.setString(_tokenKey, value);
    }
  }

  /// The last successfully-fetched /me profile, kept as a plain JSON blob so
  /// a cold start can restore a signed-in look-and-feel even when the /me
  /// call itself fails on a flaky connection — see SessionNotifier.restore().
  Future<void> cacheUserJson(String json) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_userKey, json);
  }

  Future<String?> loadCachedUserJson() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString(_userKey);
  }

  Future<void> clearCachedUser() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_userKey);
  }

  Options get _options => Options(
        headers: _token == null ? null : {'Authorization': 'Bearer $_token'},
      );

  String _normalizePath(String path) {
    if (path.startsWith('/api/v1/')) {
      return path.substring('/api/v1'.length);
    }
    if (path.startsWith('api/v1/')) {
      return '/${path.substring('api/v1/'.length)}';
    }
    return path.startsWith('/') ? path : '/$path';
  }

  Future<ApiResult> get(String path, {Map<String, dynamic>? query}) =>
      _send(() => _dio.get(_normalizePath(path), queryParameters: _clean(query), options: _options));

  Future<ApiResult> post(String path, {Map<String, dynamic>? body, Map<String, dynamic>? query}) =>
      _send(() => _dio.post(_normalizePath(path), data: body, queryParameters: _clean(query), options: _options));

  Future<ApiResult> put(String path, {Map<String, dynamic>? body}) =>
      _send(() => _dio.put(_normalizePath(path), data: body, options: _options));

  Future<ApiResult> delete(String path) =>
      _send(() => _dio.delete(_normalizePath(path), options: _options));

  Future<ApiResult> postMultipart(String path, FormData form) =>
      _send(() => _dio.post(_normalizePath(path), data: form, options: _options));

  /// One reusable primitive for every private-disk file the API streams
  /// (KYC documents, lease/listing documents, maintenance photos) — add a
  /// new resource's "view this file" action by calling this, not by hand-
  /// rolling another raw Dio call per feature.
  Future<BinaryResult> getBytes(String path) async {
    late Response<List<int>> res;
    try {
      res = await _dio.get<List<int>>(
        _normalizePath(path),
        options: Options(
          headers: _token == null ? null : {'Authorization': 'Bearer $_token'},
          responseType: ResponseType.bytes,
          validateStatus: (_) => true,
        ),
      );
    } on DioException catch (e) {
      throw ApiException('network_error', _networkMessage(e), status: e.response?.statusCode);
    }

    if ((res.statusCode ?? 500) >= 400) {
      var message = 'Could not load the document.';
      try {
        final map = jsonDecode(utf8.decode(res.data ?? const [])) as Map;
        final err = (map['error'] as Map?)?.cast<String, dynamic>();
        message = (err?['message'] as String?) ?? message;
      } catch (_) {
        // Not JSON (e.g. a plain 404 page) — the generic message stands.
      }
      throw ApiException('not_found', message, status: res.statusCode);
    }

    return BinaryResult(
      res.data ?? const [],
      contentType: res.headers.value('content-type'),
      filename: _filenameFromDisposition(res.headers.value('content-disposition')),
    );
  }

  String? _filenameFromDisposition(String? header) {
    if (header == null) return null;
    final match = RegExp('filename="?([^";]+)"?').firstMatch(header);
    return match?.group(1);
  }

  /// Drop null/empty params and flatten lists to CSV, which is what the
  /// PHP side's input_list() expects.
  Map<String, dynamic>? _clean(Map<String, dynamic>? query) {
    if (query == null) return null;
    final out = <String, dynamic>{};
    query.forEach((k, v) {
      if (v == null) return;
      if (v is List) {
        if (v.isEmpty) return;
        out[k] = v.join(',');
      } else if (v is String && v.isEmpty) {
        return;
      } else {
        out[k] = v;
      }
    });
    return out;
  }

  Future<ApiResult> _send(Future<Response> Function() call) async {
    late Response res;
    try {
      res = await call();
    } on DioException catch (e) {
      throw ApiException(
        'network_error',
        _networkMessage(e),
        status: e.response?.statusCode,
      );
    }

    final body = res.data;
    if (body is! Map) {
      // Almost always an Apache HTML error page rather than our JSON.
      throw ApiException(
        'bad_response',
        'Unexpected response from the server (HTTP ${res.statusCode}).',
        status: res.statusCode,
      );
    }

    final map = body.cast<String, dynamic>();
    if (map['ok'] == true) {
      return ApiResult(
        map['data'],
        meta: (map['meta'] as Map?)?.cast<String, dynamic>(),
        message: map['message'] as String?,
        raw: map,
      );
    }

    final err = (map['error'] as Map?)?.cast<String, dynamic>() ?? const {};
    // Prefer the specific field error ("The phone has already been taken.")
    // over the generic "Please check the fields you submitted." every
    // validation_error carries — every screen just reads ApiException.message
    // directly, so this has to happen here rather than per-screen.
    final fields = (err['fields'] as Map?)?.cast<String, dynamic>();
    final firstFieldMessages = fields != null && fields.isNotEmpty ? fields.values.first : null;
    final fieldMessage =
        firstFieldMessages is List && firstFieldMessages.isNotEmpty ? firstFieldMessages.first as String? : null;

    throw ApiException(
      (err['code'] as String?) ?? 'server_error',
      fieldMessage ?? (err['message'] as String?) ?? 'Something went wrong.',
      status: res.statusCode,
      data: map,
    );
  }

  String _networkMessage(DioException e) {
    return switch (e.type) {
      DioExceptionType.connectionTimeout ||
      DioExceptionType.sendTimeout ||
      DioExceptionType.receiveTimeout =>
        'The server took too long to respond.',
      DioExceptionType.connectionError =>
        'Cannot reach the server. Check your internet connection.',
      _ => e.message ?? 'Network error.',
    };
  }
}
