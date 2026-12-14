# Staj Takip Sistemi · 5. sürüm · Tasarım 2

[Uygulamayı aç](https://tasarim2.stajtakipsistemi.com/)

Okul, alan ve sınıf menülerinden öğrenci kayıtlarına ulaşabilir, bir veliye birden fazla öğrenci bağlayabilir ve staj yerleşimlerini takip edebilirsiniz. Aylık raporlar devamsızlıkları sınıf bazında gösterir. Tema tercihi tarayıcıda saklanır.

## Yerel çalıştırma

PHP 8.4, PDO SQLite ve mbstring gerekir. PHP farklı bir konumdaysa `PHP_BIN` ortam değişkenini ayarlayın. Bu klasörde aşağıdaki komutları çalıştırın.

```bash
export STS_RUNTIME="$(mktemp -d)"
./bin/php bin/console.php migrate
./bin/php bin/console.php seed-demo
./bin/php -S 127.0.0.1:8080 -t public public/router.php
```

Yeni yerel veritabanı için üretilen giriş bilgilerini terminalden alın. [Yerel uygulamayı açın](http://127.0.0.1:8080/). Aynı verilerle devam etmek için sonraki çalıştırmalarda aynı `STS_RUNTIME` dizinini kullanın ve ilk iki PHP komutunu atlayın.

## Testler

Node.js ve Python 3 ile `./bin/test` komutunu çalıştırın. Bu komut PHP sözdizimini, ana JavaScript dosyasını, uygulama kurallarını ve yalıtılmış HTTP senaryolarını kontrol eder.

Profil fotoğrafı işleme için Pillow gerekir. Kullanıcı dosyalarını, SQLite veritabanını ve SMTP ayarlarını web kökünün ve deponun dışında tutun. Web sunucusunun belge kökü yalnızca `public/` olmalıdır.
