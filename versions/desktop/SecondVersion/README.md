# STS Desktop SecondVersion · 2.1.0

## Windows x64

**[↓ Windows için indir · STS-Kurulum.exe](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-Kurulum.exe)** · [Kurulumsuz sürüm](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-Tasinabilir.exe)

## macOS

**[↓ Apple Silicon · M serisi (önizleme)](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-macOS-arm64.dmg)** · [Intel Mac](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-macOS-x64.dmg)

## Linux x64

**[↓ Ubuntu / Debian · DEB](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-Linux-amd64.deb)** · [AppImage](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/STS-Linux-x86_64.AppImage)

Yalnızca cihazınıza uygun dosyayı indirin. [SHA-256 değerleri](https://github.com/curoc1/Staj-Takip-Sistemi/releases/download/desktop-v2.1.0/SHA256SUMS.txt) · [Sürüm notları](https://github.com/curoc1/Staj-Takip-Sistemi/releases/tag/desktop-v2.1.0)

Windows paketlerinde yayıncı imzası yoktur. Mac sürümlerinde Apple Developer ID imzası ve noter onayı yoktur. İşletim sistemi kurulumu engelleyebilir. Kurum cihazlarında yöneticinizin onayladığı kurulum yöntemini kullanın.

## İlk kullanım

- **Windows** — Kurucuda isterseniz hedef klasörü değiştirin. **Kurulumu başlat** düğmesine basın. İşlem tamamlandığında **STS’yi aç** seçeneğini kullanın.
- **macOS** — Apple menüsünden **Bu Mac Hakkında** bölümüne bakın. M serisi çip için Apple Silicon, Intel işlemci için Intel paketini seçin. DMG dosyasını açıp uygulamayı Uygulamalar klasörüne taşıyın.
- **Linux** — DEB paketini yazılım merkezinde açın. AppImage için dosya özelliklerinden çalıştırma izni verin. AppImage sisteminizde FUSE desteği gerektirebilir.

İnternete bağlanın ve üst çubuktan okulunuzun kullandığı tasarımı seçin. Sekiz tasarımın kayıtları farklı olabilir. Tasarım değiştirmek oturumu kapatır. Kurum hesabınızla giriş yaptığınızda Okullar, Raporlar ve Denetim Günlüğü kısayolları hesabınızın yetkileriyle çalışır.

## Kullanım ve güvenlik

- Açık ve koyu tema uygulamanın araç çubuğunu ve ayarlarını değiştirir. Web içeriğinin renkleri seçilen tasarıma bağlıdır.
- PDF ve yazdırma işlemlerinde öğrenci bilgilerini koruyun. Ortak bilgisayarda oturumu kapatın. Taşınabilir uygulama da yerel profil oluşturabilir.
- PIN kilidi açık oturumun ekranda görünmesini engeller. Kurum parolasından ayrıdır.
- İstemci GitHub Releases üzerinden sürüm denetimi yapar. Güncellemeyi kullanıcı indirir. Taşınabilir Windows ve AppImage paketlerinde sürüm denetimini Ayarlar menüsünden başlatın.
- Windows’ta kaldırmak için Windows Ayarları → Uygulamalar → STS Masaüstü yolunu izleyin.

## Kaynaktan derleme

Node.js 22 ile bu klasörde çalıştırın.

```sh
npm ci
npm run check
node --test
npm start
```

Windows x64 için `npm run build:win` komutundan sonra PowerShell üzerinden `./installer/build.ps1` çalıştırın. Modern kurucu, NSIS paketini içerir. macOS üzerinde `npm run build:mac`, Linux üzerinde `npm run build:linux` komutunu kullanın. Çıktılar `dist` klasörüne yazılır.
