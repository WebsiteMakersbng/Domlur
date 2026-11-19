import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import 'package:share_plus/share_plus.dart';

import '../core/api_client.dart';
import '../core/theme.dart';

/// Camera-or-gallery photo picker for a KYC document. Matches web's file
/// input for the common case (a phone photo of an ID); PDF upload isn't
/// supported here since image_picker only handles images — a smaller, clearly
/// scoped gap versus web's `accept="image/jpeg,image/png,.pdf"`.
Future<File?> pickKycFile(BuildContext context) async {
  final source = await showModalBottomSheet<ImageSource>(
    context: context,
    builder: (ctx) => SafeArea(
      child: Wrap(children: [
        ListTile(
          leading: const Icon(Icons.photo_camera_outlined),
          title: const Text('Camera'),
          onTap: () => Navigator.pop(ctx, ImageSource.camera),
        ),
        ListTile(
          leading: const Icon(Icons.photo_library_outlined),
          title: const Text('Gallery'),
          onTap: () => Navigator.pop(ctx, ImageSource.gallery),
        ),
      ]),
    ),
  );
  if (source == null) return null;
  final picked = await ImagePicker().pickImage(source: source, imageQuality: 85, maxWidth: 2000);
  return picked == null ? null : File(picked.path);
}

/// Fetches an authenticated document (KYC upload, etc.) and shows it —
/// inline for images, and via native viewer / share sheet for PDFs.
Future<void> showKycDocument(BuildContext context, WidgetRef ref, {required String documentPath}) async {
  showDialog(
    context: context,
    builder: (_) => const Center(child: CircularProgressIndicator(color: Brand.amber)),
    barrierDismissible: false,
  );
  try {
    final result = await ApiClient.instance.getBytes(documentPath);
    if (!context.mounted) return;
    Navigator.of(context, rootNavigator: true).pop();
    final isImage = (result.contentType ?? '').startsWith('image/');
    if (isImage) {
      showDialog(
        context: context,
        builder: (_) => Dialog(
          child: InteractiveViewer(child: Image.memory(Uint8List.fromList(result.bytes))),
        ),
      );
    } else {
      final filename = result.filename ?? 'kyc_document.pdf';
      final tempDir = Directory.systemTemp;
      final tempFile = File('${tempDir.path}/$filename');
      await tempFile.writeAsBytes(result.bytes);

      if (!context.mounted) return;
      showDialog(
        context: context,
        builder: (dialogCtx) => AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
          title: const Row(
            children: [
              Icon(Icons.picture_as_pdf, color: Brand.danger, size: 26),
              SizedBox(width: 10),
              Expanded(
                child: Text('KYC Document', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
              ),
            ],
          ),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                filename,
                style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5),
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
              ),
              const SizedBox(height: 6),
              Text(
                'Size: ${(result.bytes.length / 1024).toStringAsFixed(1)} KB',
                style: const TextStyle(color: Brand.muted, fontSize: 12),
              ),
              const SizedBox(height: 14),
              const Text(
                'Open with your phone’s PDF viewer or share the file.',
                style: TextStyle(color: Brand.charcoalSoft, fontSize: 13),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogCtx),
              child: const Text('Close'),
            ),
            ElevatedButton.icon(
              onPressed: () async {
                Navigator.pop(dialogCtx);
                await SharePlus.instance.share(
                  ShareParams(
                    files: [XFile(tempFile.path, mimeType: 'application/pdf')],
                    subject: 'KYC Document: $filename',
                  ),
                );
              },
              icon: const Icon(Icons.open_in_new, size: 18),
              label: const Text('Open / View PDF'),
            ),
          ],
        ),
      );
    }
  } on ApiException catch (e) {
    if (!context.mounted) return;
    Navigator.of(context, rootNavigator: true).pop();
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
  } catch (e) {
    if (!context.mounted) return;
    Navigator.of(context, rootNavigator: true).pop();
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Failed to load document: $e')));
  }
}
