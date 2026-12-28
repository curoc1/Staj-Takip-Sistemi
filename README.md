# 12A Yazılım Projesi 2026 — Staj Takip Sistemi (`stajtakipsistemi.com`)

12A Bilişim Teknolojileri 2026-2027 grup yazılım projesi kapsamında geliştirilen **Staj Takip Sistemi** sürümleri tek bir düzenli çatı altında toplanmıştır.

## Windows x64

**[↓ Windows için indir · STS-Kurulum.exe](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-Kurulum.exe)** · [Kurulumsuz sürüm](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-Tasinabilir.exe)

## macOS

**[↓ Apple Silicon · M serisi (önizleme)](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-macOS-arm64.dmg)** · [Intel Mac](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-macOS-x64.dmg)

## Linux x64

**[↓ Ubuntu / Debian · DEB](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-Linux-amd64.deb)** · [AppImage](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-Linux-x86_64.AppImage)

Yalnızca cihazınıza uygun dosyayı indirin. [SHA-256 değerleri](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/SHA256SUMS.txt) · [Sürüm notları](https://github.com/curoc1/Staj-Takip-Sistemi/releases/tag/desktop-v2.1.0)

Windows paketlerinde yayıncı imzası yoktur. Mac sürümlerinde Apple Developer ID imzası ve noter onayı yoktur. İşletim sistemi kurulumu engelleyebilir. Kurum cihazlarında yöneticinizin onayladığı kurulum yöntemini kullanın.

**[Etkileşimli demo](https://demo.stajtakipsistemi.com/)** · [Çevrimdışı demo ZIP](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.0.0/STS-Demo.zip) — Klasörü çıkarıp `index.html` dosyasını açın. Demo örnek verilerle çalışır.

## 28 Aralık 2026 · Sunum

[Sunum akışı ve sekiz tasarım](sunum/) · [Çevrimdışı renk karşılaştırması](sunum/renkler/) · [Tasarım 4](https://tasarim4.stajtakipsistemi.com/) · [Tasarım 7](https://tasarim7.stajtakipsistemi.com/)

## Sürümler

| Klasör | Sürüm | Açıklama |
| --- | --- | --- |
| [`versions/demo/`](versions/demo/) | Demo | [Etkileşimli sınıf demosu](https://demo.stajtakipsistemi.com/) · Örnek veriler |
| [`versions/demo-legacy/`](versions/demo-legacy/) | Arşiv | İlk tanıtım sayfası ve arka plan videosu |
| [`versions/first/`](versions/first/) | FirstVersion | İlk tam sürüm (PHP 8.4 + SQLite, ilk mimari ve teslim dokümanları) |
| [`versions/second/`](versions/second/) | SecondVersion | Önceki PHP/SQLite sürümü ve çok okullu hiyerarşik yapı |
| [`versions/third/`](versions/third/) | ThirdVersion | V3 kaynak kodu, beş tasarım ve e-posta otomasyonu |
| [`versions/fourth/`](versions/fourth/) | FourthVersion | Web, Android ve Windows istemci kaynakları |
| [`versions/fifth/`](versions/fifth/) | FifthVersion | Ortak uygulama, sekiz tasarım ve istemci kaynakları |
| [`versions/desktop/FirstVersion/`](versions/desktop/FirstVersion/) | Desktop FirstVersion | İlk Electron yönetim uygulaması · Arşiv |
| [`versions/desktop/SecondVersion/`](versions/desktop/SecondVersion/) | Desktop SecondVersion | Sekiz tasarım, tema seçimi, PIN kilidi, PDF ve sürüm denetimi |

## Yerel deneme

PHP 8.4, PDO SQLite ve mbstring bulunan bir bilgisayarda depo kökünden başlayın. Her tasarım kendi çalışma dizinini oluşturur. Aşağıdaki komutları boş bir yerel kopyada çalıştırın.

```sh
cd "versions/fifth/4. Tasarım"
php bin/console.php migrate
php bin/console.php seed-demo
php -S 127.0.0.1:8080 -t public public/router.php
```

Tarayıcıda http://127.0.0.1:8080 adresini açın. Örnek giriş bilgilerini paylaşmayın. E-posta gönderimi ayrı yapılandırma gerektirir. Test paketi bulunan dizinlerde `php tests/run.php` komutunu kullanabilirsiniz.

## Güvenlik ve Gizlilik Notu

Veritabanı dosyaları (`.sqlite`, `.db`), ortam yapılandırmaları (`.env`), çalışma zamanı verileri ve sunucuya özgü dağıtım/anahtar dosyaları herkese açık depoya dahil edilmemiştir.

## Telif ve kullanım

Projenin özgün kaynak kodu ve özgün tasarımları herkese açık olarak görüntülenebilir; açık kaynak lisansı verilmemektedir. Tüm hakları saklıdır. GitHub hizmet koşulları ve yürürlükteki hukukun tanıdığı haklar dışında kullanım, değiştirme ve yeniden dağıtım için ilgili hak sahiplerinin izni gerekir. Üçüncü taraf bileşenleri kendi lisanslarına tabidir.
