import 'dart:io';

import 'package:path_provider/path_provider.dart';

Future<String?> readVaultCiphertext() async {
  try {
    final dir = await getApplicationDocumentsDirectory();
    final file = File('${dir.path}/emora_vault.enc');
    if (await file.exists()) {
      return await file.readAsString();
    }
  } catch (_) {}
  return null;
}

Future<bool> writeVaultCiphertext(String encrypted) async {
  try {
    final dir = await getApplicationDocumentsDirectory();
    final file = File('${dir.path}/emora_vault.enc');
    await file.writeAsString(encrypted, flush: true);
    return true;
  } catch (_) {
    return false;
  }
}

Future<void> deleteVaultFile() async {
  try {
    final dir = await getApplicationDocumentsDirectory();
    final file = File('${dir.path}/emora_vault.enc');
    if (await file.exists()) {
      await file.delete();
    }
  } catch (_) {}
}
