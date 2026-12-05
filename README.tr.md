# Smart Campaign Composer

**Dil:** Türkçe · [English](README.md)

Pazarlamacı bir kampanya brief'i yazar; Claude hedef kitle kuralını ve seçilen kanallar için SMS ve email metinlerini
çıkarır; pazarlamacı metinleri düzenleyip onaylar; mesajlar kuyruk üzerinden mock bir sağlayıcıya gönderilir; gönderim
durumu ve kampanya verimliliği bir dashboard'dan izlenir. Gerçek kişilere mesaj gitmez: kullanıcılar sahte, gönderim mock.

**Durum:** MVP uçtan uca çalışıyor. Sonrası için planlanan özellikler
[Henüz yapılmayanlar](#henüz-yapılmayanlar) bölümünde listelenir.

## Gereksinimler

- Docker Compose 2.23 ya da daha yeni bir sürümle Docker; satır içi içerikli `configs` bunu gerektirir (Docker Engine 29.9
  ve Compose 5.7 ile doğrulandı)
- Boş `8080`, `8081`, `5173` ve `9090` portları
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
| http://localhost:5173/dashboard | Gönderim paneli (giriş gerekir) |
| http://localhost:8080/health | Backend sağlık kontrolü: süreç cevap veriyor |
| http://localhost:8080/health/ready | Hazır olma: veritabanı ve Redis cevap verince 200, vermezse 503; işçileri ve zamanlayıcıyı da bildirir |
| http://localhost:8080/metrics | Prometheus metrikleri (bearer token, bkz. [Ayarlar](#ayarlar)) |
| http://localhost:9090 | `/metrics`'i her 5 saniyede okuyan Prometheus |
| http://localhost:8080/horizon | Horizon kuyruk paneli (giriş gerekir) |
| http://localhost:8081 | Sahte sağlayıcının gelen kutusu: kabul ettiği bütün SMS ve email'ler (giriş istemez; yerelde çalışan sahte bir servis) |

**Demo giriş:** `marketer@example.com` / `password` (`backend/.env` içindeki `DEMO_USER_EMAIL` ve `DEMO_USER_PASSWORD`).

## Demo akışı

Sahte LLM ile, temiz bir klonda doğrulandı:

1. `docker compose up --build` çalıştırın ve http://localhost:8080/health/ready `"status":"ready"` dönene kadar
   bekleyin.
2. http://localhost:5173 adresini açıp demo kullanıcıyla giriş yapın.
3. "Yeni kampanya": bir brief yazın, örneğin *Son 30 günde sepetine ürün ekleyip alışveriş yapmayan İstanbul'daki
   kullanıcılara %30 indirim hatırlatması gönder. Samimi ama kısa olsun.* SMS ve Email'i seçip "Kaydet ve kitleyi
   oluştur"a tıklayın.
4. 2. adım kuralı Türkçe cümlelerle, varsayımları ve kanal başına kitleyi gösterir. "İçeriğe geç"e tıklayın.
5. 3. adım SMS ve email'i siz izlerken yazar ve her alıcıyı sınırlara göre kontrol eder. İsterseniz düzenleyip
   "Kontrole geç"e tıklayın.
6. 4. adım: "Hemen gönder" seçili kalsın, "Onayla ve zamanla"ya tıklayıp onaylayın. Gönderim kartı her saniye
   güncellenir. Türkiye saatiyle 22:00 ile 09:00 arasında plan başlangıcı 09:00'a kaydırır; hemen göndermek için iki
   sessiz saat alanına aynı saati girin.
7. "Gönderim paneli" kanal başına hızı, sistem durumunu ve kampanyayı gösterir. Bazı mesajlar bilerek yeniden denenir
   ya da başarısız olur: sahte sağlayıcı küçük oranlarda hata taklit eder.
8. http://localhost:8081 sağlayıcının kabul ettiği mesajları listeler.
9. http://localhost:9090 Prometheus'tur; `scc_deliveries` ya da `rate(scc_provider_requests_total[1m])` sorgusunu
   deneyin.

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

## Ayarlar

Varsayılanlarla her şey çalışır. Aksi belirtilmedikçe değişkenler `backend/.env` içinde ayarlanır.

| Değişken | Varsayılan | Ne yapar |
|---|---|---|
| `LLM_DRIVER` | `fake` | `fake` API key olmadan çalışır; `anthropic` Claude'u çağırır (`ANTHROPIC_API_KEY` de ayarlanmalı) |
| `ANTHROPIC_MODEL`, `ANTHROPIC_EFFORT` | `claude-sonnet-5-5`, `medium` | Claude modeli ve effort |
| `LLM_FAKE_STREAM_DELAY_MS` | `15` | Sahte LLM'in akıttığı parçalar arasındaki bekleme |
| `MOCK_PROVIDER_FAILURES` | `on` | `off` taklit edilen hataları kapatır; `mock-provider`'ı yeniden başlatın |
| `MOCK_PROVIDER_LATENCY_MS` | `30-200` | Sahte sağlayıcının taklit ettiği gecikme |
| `DELIVERY_RATE_PER_SECOND` | `50` | Kanal başına saniyede gönderilen mesaj (en fazla 100), bütün kampanyalar için ortak; `horizon` ve `scheduler`'ı yeniden başlatın |
| `SEED_CUSTOMERS` | `5000` | Seed edilen müşteri sayısı; `make fresh` çalıştırın |
| `METRICS_TOKEN` | `local-metrics-token` | `/metrics` için bearer token. Kabukta ya da `compose.yaml`'ın yanındaki bir `.env` dosyasında tanımlayıp `docker compose up -d app prometheus` çalıştırın |

```sh
curl -H "Authorization: Bearer local-metrics-token" http://localhost:8080/metrics
```

Sahte LLM, brief'teki basit kalıplardan (şehir adları, "kadın" / "erkek", "sepet", "son N gün", yaş aralıkları,
kategori kelimeleri) bir kural üretir, "%15" ya da "3 al 2 öde" gibi bir indirimi okur ve metinleri bir şablondan
yazar. Claude yolu, HTTP katmanı sahtelenmiş testlerle kapsanıyor ve bir kez canlı API'ye karşı denendi. API kullanımı
Claude.ai aboneliğinden ayrı faturalandırılır.

**Sıraya konan sağlayıcı hataları:** bir hatanın nasıl ele alındığını göstermek için onaydan önce bir alıcıya dönülecek
sonuçları sıraya koyun:

```sh
curl -X POST http://localhost:8081/mock/scenarios -H "Content-Type: application/json" \
  -d '{"to": "+905551112233", "outcomes": ["rate_limited", "accepted"]}'
```

Sonuçlar: `accepted`, `invalid_recipient`, `rate_limited`, `unavailable`, `server_error_before_store`,
`server_error_after_store`, `timeout_before_store` ve `timeout_after_store`. `DELETE /mock/scenarios` sırayı temizler.

## Seed verisi

Her makine, sabit bir rastgelelik tohumuyla üretilen aynı sahte veriyi alır: Türkçe isimli (yaklaşık %5'i bilerek
uzun), izinleri ve telefon kullanım profilleri olan 5.000 müşteri; 7 kategoride TL fiyatlı 184 ürün; müşteri
profillerine (sadece bakan, sepeti terk eden, sadık alıcı, 60 gündür sessiz ve diğerleri) göre şekillenen yaklaşık 120
günlük ürün görüntüleme, sepete ekleme ve sipariş verisi. Seed yaklaşık 30 saniye sürer ve tek bir transaction içinde
çalışır. Ürün görselleri harici bir CDN'den (DummyJSON) gelir; internet yoksa görünmezler, geri kalan her şey çalışır.

Stack çalışırken yalnızca veriyi yeniden yüklemek için (bu, bütün kampanyaları ve mock sağlayıcının gelen kutusunu siler):

```sh
docker compose run --rm --no-deps app sh -c "php artisan db:wipe --database=provider --force && php artisan migrate:fresh --seed --force"
```

## Mimari özeti

```
tarayıcı ──▶ frontend (Vite, :5173) ──proxy /api, /sanctum, /health──▶ nginx (:8080) ──▶ app (Laravel, php-fpm)
                                                                                           │
                                          horizon (kuyruk worker'ları) ◀── redis ◀─────────┤
                                          scheduler ───────────────────────────────────────┤
                                                                                           ▼
                                                                                  postgres (scc)

app / horizon ──HTTP──▶ nginx (:8081) ──▶ mock-provider (aynı kod, ayrı süreç) ──▶ postgres (scc_provider)
tarayıcı ──▶ http://localhost:8081 (sağlayıcının gelen kutusu)
prometheus (:9090) ──her 5 sn, bearer token──▶ nginx (:8080) /metrics
```

Bir kampanyanın gönderimi (D-84):

```
onay ──tek transaction──▶ campaign_recipients + her mesaj için gönderim zamanıyla bir deliveries satırı
scheduler, her saniye ──▶ zamanı gelen satırlar ──▶ redis kuyrukları `sms` / `email` (en fazla bir saniyelik iş bekler)
horizon işçisi ──▶ son deneme belirsizse önce sağlayıcıya sor
               ──▶ iptal? izin? sınır? ──▶ gönderim sırası (eşit aralık) ──▶ sessiz saat? ──▶ mesajı al ──▶ sağlayıcı
               ──▶ sent / failed / retry_wait (sonraki zaman sessiz saatlerin dışında) / cancelled
```

| Servis | Görevi |
|---|---|
| `postgres` | PostgreSQL 18: uygulama veritabanı `scc`, test veritabanı `scc_test` ve sahte sağlayıcının veritabanı `scc_provider` |
| `redis` | Redis 8.10: kuyruklar ve cache |
| `init` | Tek seferlik kurulum: bağımlılıklar, `.env`, veritabanları, migration'lar, seed. Aşağıdaki servisler onu bekler |
| `app` | PHP 8.5 üzerinde Laravel 13 API (php-fpm) |
| `mock-provider` | Sahte SMS ve email sağlayıcısı: yalnızca sağlayıcının rotalarını yükleyen aynı kod; kendi php-fpm havuzu ve veritabanı var (D-83) |
| `nginx` | API'yi 8080, sahte sağlayıcıyı 8081 portundan sunar |
| `horizon` | Laravel Horizon kuyruk worker'ları; `sms` ve `email` kuyrukları mesajları gönderir |
| `scheduler` | Laravel scheduler; zamanı gelen mesajları her saniye kuyruğa alır |
| `frontend` | 5173 portunda Vue 3 + TypeScript geliştirme sunucusu |
| `prometheus` | 9090 portunda Prometheus 3.16; uygulamanın `/metrics` ucunu her 5 saniyede okur (D-57) |

Kod `backend/` (Laravel API), `frontend/` (Vue uygulaması) ve `docker/` (imajlar, init betiği, nginx ve PostgreSQL
ayarları) klasörlerindedir. Frontend API isteklerini proxy'ler, böylece tarayıcı tek bir adres görür; giriş, Laravel
Sanctum'un SPA modunda session cookie ile yapılır (D-61).

## Mevcut özellikler

- **Segment motoru:** kural, attribute, event ve sequence koşulları içeren grupların (`all`, `any`, `none`) oluşturduğu
  bir JSON ağacıdır (D-67). JSON Schema'ya ve alan kataloğuna göre kontrol edilir ve parametreleri bağlanmış bir
  sorguya derlenir; LLM çıktısı hiçbir zaman SQL olarak çalıştırılmaz.
- **Brief'ten kural:** Claude brief'i Türkçe varsayımlar, bir link hedefi ve bir indirimle (yüzde indirim ya da
  "X al Y öde") birlikte bir kurala çevirir. Cevap, elle düzenlenmiş bir kural gibi doğrulanır; geçmezse Claude
  sorunları bir kez geri alır. Her LLM çağrısı token ve süresiyle kaydedilir.
- **İçerik:** SMS ve email metinleri Claude yazdıkça akarak gelir. Metinler `{{first_name}}`, `{{last_name}}`,
  `{{city}}` ve `{{link}}` kullanabilir; HTML, URL ve bilinmeyen yer tutucular reddedilir. Alıcının sepetteki ürünleri
  ve indirim dahil email HTML'i backend şablonundan kurulur (D-32, D-80, D-81).
- **Alıcı başına sınırlar:** SMS (160) ve email konusu (80), kişiselleştirme sonrası her alıcı için önizlemede, onayda
  ve göndermeden hemen önce kontrol edilir. Metin hiçbir zaman kısaltılmaz.
- **Pazarlamacı ekranları** Türkçe, 360 px telefondan masaüstüne (D-78, D-88): kampanya listesi, dört adımlı sihirbaz
  (brief, canlı kural düzenleyicili kitle, canlı kontrol ve önizlemeli içerik, kontrol ve onay) ve gönderim paneli.
- **Onay ve gönderim** (D-84): onay, alıcıları ve ürünlerini tek bir transaction'da sabitler ve kampanyayı kilitler.
  Gönderim hemen ya da belirlenen saatte başlar, sessiz saatlere uyar (varsayılan 22:00–09:00, Türkiye saati), kanal
  başına hıza göre eşit aralıklarla dağıtılır, izni ve sınırları yeniden kontrol eder ve artan aralıklarla yeniden
  dener. Kampanyalar iptal edilebilir, denemeleri biten mesajlar yeniden denenebilir.
- **Çift gönderim yok:** sahte sağlayıcı bir `Idempotency-Key` ister; belirsiz bir denemeden (5xx, timeout) sonra
  işçi yeniden göndermeden önce sağlayıcıya sorar (D-18, D-42, D-43).
- **Sahte sağlayıcı** (D-83): hataları taklit eden ve kabul edilen mesajların gelen kutusunu gösteren ayrı bir servis.
- **İzleme** (D-85): `/health/ready`, `scc_` önekli Prometheus metrikleri ve her saniye güncellenen bir panel: kanal
  başına hız, mesaj durumları, sistem durumu ve ulaşılamayanların listesiyle kampanya başına sonuçlar.
- **Ölçüm:** 5.000 müşteriyle 7.007 mesaj 2,2 saniyede onaylandı ve 170 saniyede gönderildi; hiçbir kanal hızını
  aşmadı ve sağlayıcı her mesajı tam bir kez aldı.
- **Testler:** 200 backend testi ve 120 frontend testi.

<details>
<summary>API uçları</summary>

Giriş dışındaki bütün uçlar oturum ister. Hatalar kod ve parametre olarak döner, örneğin
`{"error": {"code": "invalid_credentials", "params": {}}}`.

| Uç | Amacı |
|---|---|
| `POST /api/login`, `POST /api/logout`, `GET /api/me` | CSRF korumalı oturum girişi (dakikada 5 deneme) |
| `GET /api/catalog` | Kurallar için alanlar, operatörler, olaylar, sınırlar, iller ve kategoriler |
| `POST /api/segments/preview` | Bir kuralı doğrular ve kanal başına kitle büyüklüğünü döner |
| `GET`, `POST /api/campaigns`; `GET /api/campaigns/{id}` | Kampanyaları listeler, oluşturur ve okur |
| `POST /api/campaigns/{id}/segment/generate` | LLM ile brief'ten kural |
| `PUT /api/campaigns/{id}/segment`, `/link`, `/offer` | Düzenlenmiş kuralı, link hedefini ya da indirimi kaydeder |
| `POST /api/campaigns/{id}/contents/{channel}/generate` | Kanalın metinlerini yazar, Server-Sent Events olarak akıtır |
| `PUT /api/campaigns/{id}/contents/{channel}` | Düzenlenmiş metinleri kontrollerden sonra kaydeder |
| `POST /api/campaigns/{id}/contents/{channel}/preview` | Kaydedilmemiş metinleri doldurur ve her alıcıyı kontrol eder |
| `GET /api/campaigns/{id}/contents/email/preview` | Kayıtlı email'in HTML'i |
| `POST /api/campaigns/{id}/plan`, `/approve`, `/cancel`, `/retry-failed` | Gönderimi planlar, onaylar, iptal eder ve yeniden dener |
| `GET /api/campaigns/{id}/deliveries/summary`, `/deliveries/not-sent` | Mesaj sayıları ve gönderilemeyen mesajlar |
| `GET /api/dashboard` | Gönderim panelinin verisi |
| `POST /v1/sms`, `POST /v1/email`, `GET /v1/messages/{key}` | Sahte sağlayıcı (8081 portu) |

</details>

## Henüz yapılmayanlar

- Bilinen sınır: Docker Desktop for Windows'ta sahte sağlayıcı toplamda saniyede yaklaşık 60 mesaj alıyor (ölçüldü);
  bu, kanal başına saniyede 50 mesajlık varsayılan gönderim sınırından düşük. Gönderim bu durumda sağlayıcıyla
  sınırlanır: makinenin yüküne göre kanal başına saniyede yaklaşık 15–30 mesaj ölçtük. Geliştirme ortamının sınırı
  olarak kabul edildi (D-83)
- Gönderim panelinde tıklama, dönüşüm ve gelir: tıklama takibi gerektirir (P4, D-47)
- Grafana: planlanmadı; Prometheus'un kendi arayüzü kullanılır (D-57)
- MVP'den sonrası için planlananlar: çoklu gönderim, demo zaman hızlandırmasıyla birlikte planlayıcı (D-34), ürün
  bloğu, satın alanların atlanması, tıklama takibi, davranış simülatörü (P1–P6)

Case'teki bonus maddelerden zaman yetmediği için yapılamayanlar:
- **A/B varyantları:** bir kampanyada kanal başına tek içerik var. Varyantlar için kanal başına birden çok içerik,
  onayda alıcıların bölünmesi (`campaign_recipients`) ve panelde varyant başına sonuçlar gerekir.
- **Alıcının diline göre içerik:** bütün içerik Türkçe (D-55) ve müşterilerin bir dil alanı yok. Bu alan ve dil başına
  bir içerik gerekir.
- **CI pipeline:** yok; testler yerelde `make test` ile çalışır. Testler API key istemediği için aynı komutlar bir CI
  servisinde çalıştırılabilir.

Planın tamamı [DECISIONS.tr.md](DECISIONS.tr.md) dosyasında (D-50).

## Dokümanlar

| Dosya | İçerik |
|---|---|
| [DECISIONS.tr.md](DECISIONS.tr.md) | Kararlar ve gerekçeleri |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Ortak kurallar ve git akışı |
| [CLAUDE.md](CLAUDE.md) | AI asistanı için talimatlar |
