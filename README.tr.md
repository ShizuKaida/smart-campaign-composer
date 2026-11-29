# Smart Campaign Composer

**Dil:** Türkçe · [English](README.md)

Pazarlamacı bir kampanya brief'i yazar; Claude hedef kitle kuralını ve seçilen kanallar için SMS ve email metinlerini
çıkarır; pazarlamacı metinleri düzenleyip onaylar; mesajlar kuyruk üzerinden mock bir sağlayıcıya gönderilir; gönderim
durumu ve kampanya verimliliği bir dashboard'dan izlenir. Gerçek kişilere mesaj gitmez: kullanıcılar sahte, gönderim mock.

**Durum:** geliştirme sürüyor. Altyapı (M0), veri modeli ve seed verisi (M1), segment motoru (M2) ve LLM katmanıyla
brief'ten segment üretimi (M3) ve ilk ekranlar (M4: giriş, kampanya listesi, brief ve kitle adımları) bitti; içerik
üretimi, içerik ve onay adımları ve gönderim henüz yapılmadı
(bkz. [Henüz yapılmayanlar](#henüz-yapılmayanlar)).

## Gereksinimler

- Docker Compose v2 ile Docker (Docker Engine 29.9 ve Compose 5.7 ile doğrulandı)
- Boş `8080` ve `5173` portları
- `make` isteğe bağlı: aşağıdaki her hedefin düz bir `docker compose` karşılığı var

## Kurulum ve çalıştırma

```sh
docker compose up --build
```

İlk açılışta PHP imajı oluşturulur, Composer ve npm bağımlılıkları kurulur, `backend/.env.example` dosyasından yeni bir
uygulama anahtarıyla `backend/.env` oluşturulur, migration'lar çalışır ve demo verisi eklenir. Sonraki açılışlarda
zaten hazır olan adımlar atlanır; seed yalnızca hiç müşteri yokken çalışır.

| Adres | Ne |
|---|---|
| http://localhost:5173 | Pazarlamacı ekranları (Türkçe) |
| http://localhost:8080/health | Backend sağlık kontrolü |
| http://localhost:8080/horizon | Horizon kuyruk paneli (giriş gerekir) |

**Demo giriş:** `marketer@example.com` / `password` (`backend/.env` içindeki `DEMO_USER_EMAIL` ve `DEMO_USER_PASSWORD`).

### Claude ya da sahte LLM

Backend varsayılan olarak sahte bir LLM kullanır (`LLM_DRIVER=fake`); böylece her şey API key olmadan çalışır. Sahte
LLM, brief'teki basit kalıplardan (şehir adları, "sepet", "son N gün", yaş aralıkları) bir kural üretir ve bunu
varsayımlarda belirtir.

Claude'u kullanmak için `backend/.env` içinde şunları ayarlayın:

```env
LLM_DRIVER=anthropic
ANTHROPIC_API_KEY=sk-ant-...
```

Model `claude-sonnet-5-5` (`ANTHROPIC_MODEL`), effort `medium` (`ANTHROPIC_EFFORT`). Claude yolu, HTTP katmanı
sahtelenmiş testlerle kapsanıyor; henüz canlı API'ye karşı çalıştırılmadı. API kullanımı Claude.ai aboneliğinden ayrı
faturalandırılır.

## Komutlar

| make | make olmadan | Ne yapar |
|---|---|---|
| `make up` | `docker compose up --build` | Bütün sistemi başlatır |
| `make down` | `docker compose down` | Durdurur |
| `make fresh` | `docker compose down -v` ardından `docker compose up --build` | Veri volume'larını silip temiz bir başlangıç yapar |
| `make test` | aşağıdaki iki komut | Bütün testleri çalıştırır |
| `make test-backend` | `docker compose run --rm app php artisan test` | Backend testleri (PHPUnit, ayrı bir PostgreSQL test veritabanında) |
| `make test-frontend` | `docker compose run --rm frontend npm run test:unit -- --run` | Frontend birim testleri (Vitest) |

Testler API key istemez ve mesaj göndermez.

## Seed verisi

Her makine, sabit bir rastgelelik tohumuyla üretilen aynı sahte veriyi alır:

| Veri | Miktar |
|---|---|
| Müşteriler | 500 (`SEED_CUSTOMERS`): Türkçe isimler, yaklaşık %5'i bilerek uzun; `@example.com` email adresleri; SMS ve email izinleri; müşterilerin çoğunda telefon kullanım profili |
| Ürünler | 7 kategoride 65 ürün, Türkçe adlar ve TL fiyatları. Görseller harici bir CDN'deki (DummyJSON) webp dosyaları |
| Davranış | Yaklaşık 120 günlük ürün görüntüleme ve sepete ekleme olayları, ayrıca kalemleriyle siparişler; sepetlerin çoğu siparişe dönüşmeden bırakılmış |

Miktarı değiştirmek için `backend/.env` içinde `SEED_CUSTOMERS` değerini değiştirip `make fresh` çalıştırın. Ürün
görselleri için internet gerekir; internet yoksa görseller görünmez, geri kalan her şey çalışır.

## Mimari özeti

```
tarayıcı ──▶ frontend (Vite, :5173) ──proxy /api, /sanctum, /health──▶ nginx (:8080) ──▶ app (Laravel, php-fpm)
                                                                                           │
                                          horizon (kuyruk worker'ları) ◀── redis ◀─────────┤
                                          scheduler ───────────────────────────────────────┤
                                                                                           ▼
                                                                                        postgres
```

| Servis | Görevi |
|---|---|
| `postgres` | PostgreSQL 18: uygulama veritabanı `scc` ve test veritabanı `scc_test` |
| `redis` | Redis 8.10: kuyruklar ve cache |
| `init` | Tek seferlik kurulum: bağımlılıklar, `.env`, migration'lar, seed. Aşağıdaki servisler onu bekler |
| `app` | PHP 8.5 üzerinde Laravel 13 API (php-fpm) |
| `nginx` | API'yi 8080 portundan sunar |
| `horizon` | Laravel Horizon kuyruk worker'ları |
| `scheduler` | Laravel scheduler |
| `frontend` | 5173 portunda Vue 3 + TypeScript geliştirme sunucusu |

| Klasör | İçerik |
|---|---|
| `backend/` | Laravel API |
| `frontend/` | Vue uygulaması |
| `docker/` | PHP imajı, init betiği, nginx ayarı, PostgreSQL init betiği, frontend başlangıç betiği |

Frontend API isteklerini proxy'ler; böylece tarayıcı frontend'i ve API'yi aynı adreste görür. Giriş, Laravel
Sanctum'un SPA modunda session cookie ile yapılır (D-61).

## Mevcut özellikler

- Bütün sistem tek komutla kalkar; `init` servisi bağımlılıkları, ayarları, migration'ları ve seed verisini hazırlar.
- `/health` adresinde backend sağlık kontrolü.
- CSRF korumalı oturum girişi: `POST /api/login`, `POST /api/logout`, `GET /api/me`. Diğer bütün API endpoint'leri
  giriş ister. Giriş denemeleri dakikada 5 ile sınırlı.
- Giriş hataları, oturumsuz istekler ve deneme sınırı için API hataları kod ve parametre olarak döner, örneğin
  `{"error": {"code": "invalid_credentials", "params": {}}}`.
- Horizon çalışıyor; paneli yalnızca giriş yapmış kullanıcıya açık.
- Müşteriler, ürünler, davranış olayları (ürün görüntüleme, sepete ekleme), kalemleriyle siparişler ve telefon kullanım
  profilleri için veri modeli ve yukarıda anlatılan seed verisi.
- Segment motoru: kurallar, `attribute`, `event` ve `sequence` koşulları içeren grupların (`all`, `any`, `none`)
  oluşturduğu JSON ağaçlarıdır (D-67). Kural önce bir JSON Schema'ya ve alan kataloğuna göre kontrol edilir, sonra
  parametreleri bağlanmış bir veritabanı sorgusuna çevrilir; kural metni hiçbir zaman SQL olarak çalıştırılmaz.
  - `GET /api/catalog`: alanlar, operatörler, olaylar, filtreler, sınırlar, 81 il ve ürün kategorileri.
  - `{"rule": ...}` ile `POST /api/segments/preview`: normalize edilmiş kural ve kitle büyüklüğü (`total`, `sms`,
    `email`) ya da her sorunu yolu ve koduyla listeleyen bir 422 hatası.
- Kampanyalar ve segment üretimi:
  - `brief` ve `channels` (`sms`, `email` ya da ikisi) ile `POST /api/campaigns` bir taslak oluşturur.
  - `POST /api/campaigns/{id}/segment/generate` brief'i LLM ile bir kurala çevirir. Yanıt kuralın JSON Schema'sına
    uymak zorundadır (structured outputs) ve elle düzenlenmiş bir kuralla aynı doğrulamadan geçer; geçmezse LLM
    sorunları geri alır ve bir kez daha dener. Yanıtta kural, varsayımlar (Türkçe) ve kitle büyüklüğü bulunur.
  - `PUT /api/campaigns/{id}/segment` elle düzenlenmiş bir kuralı kaydeder; `GET /api/campaigns/{id}` kampanyayı döndürür;
    `GET /api/campaigns` kampanyaları en yeniden eskiye, sayfa başına 20 tane listeler.
  - Her LLM çağrısı token, süre ve doğrulama hatalarıyla birlikte `llm_calls` tablosuna yazılır.
- Türkçe pazarlamacı ekranları (Element Plus ile Vue 3); 360 px genişlikten itibaren telefonda ve masaüstünde kullanılabilir (D-78):
  - Giriş ve kampanya listesi: ad, kanallar, durum ve oluşturulma tarihi (masaüstünde tablo, telefonda kartlar).
  - 1. adım: brief, isteğe bağlı ad ve kanallar. Kaydedince kampanya oluşur ve kural üretimi başlar.
  - 2. adım: Türkçe cümlelerle kural, LLM'in varsayımları, kuralı sahte LLM yazdıysa bir etiket ve seçilen kanallar
    için kitle büyüklüğü. LLM hataları, tekrar deneme ya da kuralı elle kurma seçeneğiyle gösterilir.
  - Kural düzenleyici: 3 seviyeye kadar grup ve kataloğun koşulları. Her değişiklikten 400 ms sonra backend kuralı
    kontrol edip kitleyi sayar; sorunlar ait oldukları koşulun yanında gösterilir ve kural geçerli olana kadar
    kaydedilemez. Düzenlerken canlı kitle ve kaydetme düğmeleri ekranın altında görünür kalır. Elle düzenlenmiş bir
    kuralı yeniden üretmeden önce onay istenir.
- Testler: 81 backend testi ve 45 frontend testi.

## Henüz yapılmayanlar

- Kampanya sihirbazının içerik ve onay adımları (M6)
- SMS ve email içerik üretimi, ekrana akarak (M5)
- Mock SMS ve email sağlayıcısı (M7)
- Onay, zamanlama, kuyrukla gönderim, rate limit ve retry (M8)
- Dashboard, `/health/ready`, `/metrics` ve Prometheus sunucusu (M9)
- MVP'den sonrası için planlananlar: çoklu gönderim, planlayıcı, ürün bloğu, satın alanların atlanması, tıklama takibi,
  davranış simülatörü (P1–P6)
- `make` Windows'ta varsayılan olarak yok; orada "make olmadan" sütunundaki komutları kullanın

Planın tamamı [DECISIONS.tr.md](DECISIONS.tr.md) dosyasında (D-50).

## Dokümanlar

| Dosya | İçerik |
|---|---|
| [DECISIONS.tr.md](DECISIONS.tr.md) | Kararlar ve gerekçeleri |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Ortak kurallar ve git akışı |
| [CLAUDE.md](CLAUDE.md) | AI asistanı için talimatlar |
