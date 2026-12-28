package com.stajtakipsistemi.okul;

import android.content.ContentResolver;
import android.content.ContentValues;
import android.content.Context;
import android.net.Uri;
import android.provider.MediaStore;
import android.webkit.CookieManager;
import android.webkit.URLUtil;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.URL;
import javax.net.ssl.HttpsURLConnection;

final class SchoolDownload {
    // Re-evaluate the origin and cookie path before every request, including redirects.
    static void save(Context context, String address, String agent) throws IOException {
        for (int hop = 0; hop <= 5 && SchoolOrigin.allows(address); hop++) {
            HttpsURLConnection request = (HttpsURLConnection) new URL(address).openConnection();
            try {
                request.setInstanceFollowRedirects(false);
                request.setUseCaches(false);
                request.setConnectTimeout(15000);
                request.setReadTimeout(30000);
                request.setRequestProperty("User-Agent", agent);
                String cookies = CookieManager.getInstance().getCookie(address);
                if (cookies != null) request.setRequestProperty("Cookie", cookies);
                int status = request.getResponseCode();
                if (status == 301 || status == 302 || status == 303 || status == 307 || status == 308) {
                    String destination = request.getHeaderField("Location");
                    if (destination == null) break;
                    address = new URL(request.getURL(), destination).toExternalForm();
                    continue;
                }
                if (status != 200) break;
                String mime = request.getContentType();
                mime = mime == null ? "application/octet-stream" : mime.split(";", 2)[0].trim();
                String disposition = request.getHeaderField("Content-Disposition");
                if ("text/html".equalsIgnoreCase(mime) && (disposition == null
                        || !disposition.toLowerCase(java.util.Locale.ROOT).startsWith("attachment"))) {
                    throw new IOException("Oturum veya dosya geçersiz");
                }
                String name = URLUtil.guessFileName(address, disposition, mime)
                        .replaceAll("[\\p{Cntrl}/\\\\:\\p{Cf}]", "_");
                if (name.startsWith(".") || name.isEmpty()) name = "STS-" + name;
                try (InputStream input = request.getInputStream()) {
                    publish(context.getContentResolver(), input, name, mime);
                }
                return;
            } finally {
                request.disconnect();
            }
        }
        throw new IOException("İndirme tamamlanamadı");
    }

    private static void publish(ContentResolver resolver, InputStream input, String name, String mime)
            throws IOException {
        ContentValues metadata = new ContentValues();
        metadata.put(MediaStore.Downloads.DISPLAY_NAME, name);
        metadata.put(MediaStore.Downloads.MIME_TYPE, mime);
        metadata.put(MediaStore.Downloads.IS_PENDING, 1);
        Uri item = resolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, metadata);
        if (item == null) throw new IOException("Dosya oluşturulamadı");
        boolean published = false;
        try {
            try (OutputStream output = resolver.openOutputStream(item)) {
                if (output == null) throw new IOException("Dosya açılamadı");
                byte[] buffer = new byte[16384];
                int count;
                while ((count = input.read(buffer)) != -1) output.write(buffer, 0, count);
            }
            metadata.clear();
            metadata.put(MediaStore.Downloads.IS_PENDING, 0);
            if (resolver.update(item, metadata, null, null) != 1) throw new IOException("Dosya kaydedilemedi");
            published = true;
        } finally {
            if (!published) resolver.delete(item, null, null);
        }
    }

    private SchoolDownload() {}
}
