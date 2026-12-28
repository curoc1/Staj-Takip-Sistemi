package com.stajtakipsistemi.okul;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ClipData;
import android.content.Intent;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.view.WindowInsets;
import android.webkit.*;
import android.widget.FrameLayout;
import android.widget.Toast;
import java.io.ByteArrayInputStream;
import java.util.ArrayList;
import java.util.LinkedHashSet;
import java.util.Locale;
import java.util.Set;

public final class SchoolActivity extends Activity {
    private static final int PICK_FILE = 1;
    private WebView school;
    private ValueCallback<Uri[]> pendingFiles;
    private boolean picking;
    private boolean downloading;

    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        FrameLayout root = new FrameLayout(this);
        school = new WebView(this);
        root.addView(school);
        setContentView(root);
        if (Build.VERSION.SDK_INT >= 30) {
            getWindow().setDecorFitsSystemWindows(false);
            root.setOnApplyWindowInsetsListener((view, insets) -> {
                android.graphics.Insets edges = insets.getInsets(WindowInsets.Type.systemBars()
                        | WindowInsets.Type.displayCutout() | WindowInsets.Type.ime());
                view.setPadding(edges.left, edges.top, edges.right, edges.bottom);
                return WindowInsets.CONSUMED;
            });
            root.requestApplyInsets();
        }

        WebSettings settings = school.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setAllowFileAccess(false);
        settings.setAllowContentAccess(false);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        CookieManager.getInstance().setAcceptThirdPartyCookies(school, false);
        ServiceWorkerController workers = ServiceWorkerController.getInstance();
        workers.getServiceWorkerWebSettings().setAllowFileAccess(false);
        workers.getServiceWorkerWebSettings().setAllowContentAccess(false);
        workers.setServiceWorkerClient(new ServiceWorkerClient() {
            @Override public WebResourceResponse shouldInterceptRequest(WebResourceRequest request) {
                return restrict(request);
            }
        });
        school.setWebViewClient(new WebViewClient() {
            @Override public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                boolean blocked = !SchoolOrigin.allows(request.getUrl().toString());
                if (blocked && request.isForMainFrame()) message("Bu bağlantı okul sitesi dışında.");
                return blocked;
            }
            @Override public WebResourceResponse shouldInterceptRequest(WebView view, WebResourceRequest request) {
                return restrict(request);
            }
            @Override public void onPageStarted(WebView view, String url, android.graphics.Bitmap icon) {
                finishChoice(null);
            }
            @Override public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame() && !isFinishing() && !isDestroyed()) {
                    new AlertDialog.Builder(SchoolActivity.this)
                            .setTitle("Okul sayfası açılamadı")
                            .setMessage("İnternet bağlantınızı kontrol edip okul girişini yeniden açabilirsiniz.")
                            .setPositiveButton("Okul girişini aç", (dialog, button) -> school.loadUrl(SchoolOrigin.ENTRY))
                            .setNegativeButton("Kapat", null).show();
                }
            }
        });
        school.setWebChromeClient(new WebChromeClient() {
            @Override public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback,
                                                       FileChooserParams params) {
                if (picking || !SchoolOrigin.allows(view.getUrl())) {
                    callback.onReceiveValue(null);
                    return true;
                }
                pendingFiles = callback;
                Intent intent = new Intent(Intent.ACTION_OPEN_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE);
                Set<String> types = new LinkedHashSet<>();
                for (String group : params.getAcceptTypes()) {
                    for (String raw : group.split(",")) {
                        String type = raw.trim().toLowerCase(Locale.ROOT);
                        if (type.startsWith(".")) {
                            type = MimeTypeMap.getSingleton().getMimeTypeFromExtension(type.substring(1));
                        }
                        if (type != null && type.contains("/")) types.add(type);
                    }
                }
                intent.setType(types.size() == 1 ? types.iterator().next() : "*/*");
                if (types.size() > 1) intent.putExtra(Intent.EXTRA_MIME_TYPES, types.toArray(new String[0]));
                intent.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, params.getMode() == FileChooserParams.MODE_OPEN_MULTIPLE);
                try {
                    picking = true;
                    startActivityForResult(intent, PICK_FILE);
                } catch (android.content.ActivityNotFoundException unavailable) {
                    picking = false;
                    finishChoice(null);
                    message("Dosya seçici bulunamadı.");
                }
                return true;
            }
        });
        school.setDownloadListener((url, agent, disposition, type, size) -> {
            if (!SchoolOrigin.allows(url)) {
                message("Yalnızca okul sitesindeki HTTPS dosya bağlantıları indirilebilir.");
            } else if (downloading) {
                message("Önceki indirme sürüyor.");
            } else {
                new AlertDialog.Builder(this).setTitle("Dosya indirilsin mi?")
                        .setMessage("Dosya cihazınızdaki İndirilenler klasörüne kaydedilecek.")
                        .setNegativeButton("Vazgeç", null)
                        .setPositiveButton("İndir", (dialog, which) -> download(url, agent)).show();
            }
        });
        if (Build.VERSION.SDK_INT >= 33) {
            getOnBackInvokedDispatcher().registerOnBackInvokedCallback(
                    android.window.OnBackInvokedDispatcher.PRIORITY_DEFAULT, this::navigateBack);
        }
        school.loadUrl(SchoolOrigin.ENTRY);
    }

    private static WebResourceResponse restrict(WebResourceRequest request) {
        if (SchoolOrigin.allows(request.getUrl().toString())) return null;
        return new WebResourceResponse("text/plain", "UTF-8", 403, "Forbidden", null,
                new ByteArrayInputStream(new byte[0]));
    }

    private void download(String url, String agent) {
        if (downloading) return;
        downloading = true;
        new Thread(() -> {
            boolean saved;
            try {
                SchoolDownload.save(getApplicationContext(), url, agent);
                saved = true;
            } catch (java.io.IOException | RuntimeException failure) {
                saved = false;
            }
            String result = saved ? "Dosya İndirilenler klasörüne kaydedildi."
                    : "Dosya indirilemedi. Oturumunuzu ve bağlantınızı kontrol edin.";
            runOnUiThread(() -> {
                downloading = false;
                message(result);
            });
        }, "STS download").start();
    }

    @Override protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode != PICK_FILE) return;
        picking = false;
        ArrayList<Uri> selected = new ArrayList<>();
        if (resultCode == RESULT_OK && data != null && SchoolOrigin.allows(school.getUrl())) {
            ClipData items = data.getClipData();
            if (items == null) addDocument(selected, data.getData());
            else for (int i = 0; i < items.getItemCount(); i++) addDocument(selected, items.getItemAt(i).getUri());
        }
        finishChoice(selected.isEmpty() ? null : selected.toArray(new Uri[0]));
    }

    private void addDocument(ArrayList<Uri> selected, Uri uri) {
        if (uri != null && "content".equals(uri.getScheme())
                && checkUriPermission(uri, android.os.Process.myPid(), android.os.Process.myUid(),
                Intent.FLAG_GRANT_READ_URI_PERMISSION) == android.content.pm.PackageManager.PERMISSION_GRANTED) {
            selected.add(uri);
        }
    }

    private void finishChoice(Uri[] files) {
        ValueCallback<Uri[]> callback = pendingFiles;
        pendingFiles = null;
        if (callback != null) callback.onReceiveValue(files);
    }

    private void message(String text) {
        Toast.makeText(getApplicationContext(), text, Toast.LENGTH_LONG).show();
    }

    @Override public void onBackPressed() {
        navigateBack();
    }

    private void navigateBack() {
        if (school.canGoBack()) school.goBack();
        else finish();
    }

    @Override protected void onDestroy() {
        finishChoice(null);
        school.stopLoading();
        ((FrameLayout) school.getParent()).removeView(school);
        school.destroy();
        super.onDestroy();
    }
}
