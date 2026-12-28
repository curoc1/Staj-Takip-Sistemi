# Staj Takip Sistemi | 28 Aralık 2026

**Sunum sorusu** — Hangi öğrencilerin hâlâ staj yeri aradığını öğretmen nasıl bulur?

1. Örnek okulda toplam öğrenci, yerleşen ve henüz yerleşmeyen sayılarını gösterin.
2. Okul → Alan → Sınıf yolunu izleyin. Yerleşmeyen öğrenci sayısına basıp filtreyi gösterin. Ardından filtreyi temizleyin.
3. Örnek bir profilde güncel işletme ile önceki staj ve nakil kayıtlarını karşılaştırın.
4. Aynı işlemi [Tasarım 4](https://tasarim4.stajtakipsistemi.com) ve [Tasarım 7](https://tasarim7.stajtakipsistemi.com) üzerinde gösterin. Sadece örnek kayıt kullanın.

## 8–10. hafta tasarım incelemesi

21 Aralık'ta paylaşılan inceleme görevleri aşağıda özetlenmiştir. Bunlar değerlendirme sorularıdır. Son renk tercihi henüz belgelenmedi.

| Ekran | Kontrol sorusu |
| --- | --- |
| Yan menüler | Okul ve sınıf değiştirince seçili satır ile Geri düğmesi kolay bulunuyor mu? |
| Öğrenci profili | Güncel işletme, geçmiş staj ve nakil kayıtlarından ayırt ediliyor mu? |
| Liste ve filtreler | Yerleşmeyenleri filtrele. Aktif filtre ve satıra ait işlem düğmeleri belirgin mi? |
| Kayıt formu | Öğrenci ve veli alanlarının sınırları açık mı? Boş formu kaydetmeden kapat. |
| Yönetim paneli | Toplam, yerleşen ve yerleşmeyen sayıları ile aktif sekme kolay okunuyor mu? |

Tasarım 4’te mavi vurgu (#244EC5) ve açık mavi-gri zemin (#EEF2F9), Tasarım 7’de petrol rengi vurgu (#006467) ve açık yeşil-gri zemin (#F0F6F6) kullanılıyor. Bunlar açık tema CSS değerleridir.

## Tasarım dizini

[1. tasarım](https://stajtakipsistemi.com) · [2. tasarım](https://tasarim2.stajtakipsistemi.com) · [3. tasarım](https://tasarim3.stajtakipsistemi.com) · [4. tasarım](https://tasarim4.stajtakipsistemi.com) · [5. tasarım](https://tasarim5.stajtakipsistemi.com) · [6. tasarım](https://tasarim6.stajtakipsistemi.com) · [7. tasarım](https://tasarim7.stajtakipsistemi.com) · [8. tasarım](https://tasarim8.stajtakipsistemi.com)

**Çevrimdışı renk sunumu** — Arşivi çıkartıp `sunum/renkler/index.html` dosyasını açın. 1, 2 ve 4 numaralı tasarımlarda orijinal renkleri Grafit, Orman, Mürdüm ve Bakır paletleriyle karşılaştırabilirsiniz. Bu önizleme verileri kaydetmez. 7 numaralı tasarımın petrol rengi için çevrimiçi bağlantıyı kullanın.


## 23 Kasım toplantısından kontrol başlıkları

- Okulun program türü ile sınıf adının ayrı alanlarda gösterildiğini kontrol edin.
- Hatalı form girişinde açıklamanın ilgili alana yakın olup olmadığını inceleyin.
- İşletme ve koordinatör değişikliklerinin önceki kayıtlarla birlikte izlenebildiğini gösterin.
- Yetki ve e-posta işlemleri için örnek hesap kullanın. Gerçek kişilere ileti göndermeyin.

## 28 Aralık doğrulaması

| PHP test paketi | Geçen | Başarısız |
| --- | ---: | ---: |
| 4. sürüm | 35 | 0 |
| 5. sürüm ana uygulama | 40 | 0 |
| Tasarım 1 | 40 | 0 |
| Tasarım 2 | 40 | 0 |
| Tasarım 3 | 44 | 0 |
| Tasarım 4 | 49 | 0 |

4 ve 5. sürümlerde 780 PHP dosyasının sözdizimi kontrol edildi. Tasarım 5–8 için ayrı test paketi bulunmadığından her birinde boş SQLite veritabanı kurulumu denendi. Tasarım 4 yerel kopyasında örnek veriler oluşturuldu ve giriş ekranı açıldı. Canlı adreslerde yalnızca giriş ekranına ulaşım kontrol edildi.
