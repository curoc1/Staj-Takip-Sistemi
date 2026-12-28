# STS Desktop SecondVersion · 2.0.0

## [↓ Windows için indir · STS-Kurulum.exe](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.0.0/STS-Kurulum.exe)

Kurulum için yalnızca bu dosya yeterli. Kurmadan kullanmak isterseniz [taşınabilir sürümü indirin](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.0.0/STS-Tasinabilir.exe).

Windows 10/11 x64 için Staj Takip Sistemi yönetici istemcisi. Oturum açmak için internet ve kurum hesabı gerekir.

## İlk kullanım

1. İndirdiğiniz **STS-Kurulum.exe** dosyasını açın ve kurulum sihirbazını izleyin.
2. Uygulama açılınca üst çubuktan kurumunuzun kullandığı tasarımı seçin. Sekiz adresin verileri farklı olabilir. Tasarım değişikliği oturumu kapatır.
3. Kurum hesabınızla oturum açın. Okullar, Raporlar ve Denetim Günlüğü kısayolları hesabınızın yetkileriyle çalışır.

## Kullanım ve güvenlik

- Açık ve koyu tema uygulamanın araç çubuğunu ve ayarlarını değiştirir. Web içeriğinin renkleri seçilen tasarıma bağlıdır.
- PDF ve yazdırma işlemlerinde öğrenci bilgilerini koruyun. Ortak bilgisayarda oturumu kapatın. Taşınabilir uygulama da yerel profil oluşturabilir.
- PIN kilidi açık oturumun ekranda görünmesini engeller. Kurum parolasından ayrıdır.
- İstemci GitHub Releases üzerinden sürüm denetimi yapar. Güncellemeyi kullanıcı indirir. Windows paketleri dijital olarak imzalanmamıştır. Okul bilgisayarında kurumun kurulum kurallarına uyun.
- Kaldırma için Windows Ayarları → Uygulamalar → STS Masaüstü yolunu izleyin.

## Kaynaktan derleme

Node.js 22 ile bu klasörde çalıştırın.

```sh
npm ci
npm run check
node --test
npm start
```

Windows x64 ortamında `npm run build:win` komutu iki EXE dosyasını `dist` klasörüne üretir. [Windows iş akışı](../../../.github/workflows/desktop.yml) kurulumu, pencere açılışını, kaldırmayı ve taşınabilir sürümün açılışını kontrol eder.
