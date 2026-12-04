# Smart Campaign Composer

**Dil:** Türkçe · [English](README.md)

Pazarlamacı bir kampanya brief'i yazar; Claude hedef kitle kuralını ve seçilen kanallar için SMS ve email metinlerini
çıkarır; pazarlamacı metinleri düzenleyip onaylar; mesajlar kuyruk üzerinden mock bir sağlayıcıya gönderilir; gönderim
durumu ve kampanya verimliliği bir dashboard'dan izlenir. Gerçek kişilere mesaj gitmez: kullanıcılar sahte, gönderim mock.

**Durum:** MVP uçtan uca çalışıyor. Şu bölümler bitti:
- altyapı (M0)
- veri modeli ve seed verisi (M1)
- segment motoru (M2)
- LLM katmanıyla brief'ten segment üretimi (M3)
- ilk ekranlar (M4: giriş, kampanya listesi, brief ve kitle adımları)
- akışlı SMS ve email içerik üretimi, kişiselleştirme kontrolleri ve email şablonu (M5, backend)
- içerik ve kontrol ekranları (M6: sihirbazın 3. ve 4. adımları)
- gelen kutusuyla birlikte sahte SMS ve email sağlayıcısı ve uygulamanın sağlayıcı adaptörü (M7)
- onay, sessiz saatlerle zamanlama, kuyruklu ve hız sınırlı gönderim, yeniden denemeler ve iptal (M8)
- hazır olma kontrolü ve Prometheus metrikleri, Prometheus sunucusu ve gönderim paneli (M9)

MVP'den sonrası için planlanan özellikler (çoklu gönderim, tıklama takibi ve diğerleri)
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
| http://localhost:8080/metrics | Prometheus metrikleri (bearer token, aşağıya bakın) |
| http://localhost:9090 | `/metrics`'i her 5 saniyede okuyan Prometheus |
| http://localhost:8080/horizon | Horizon kuyruk paneli (giriş gerekir) |
| http://localhost:8081 | Sahte sağlayıcının gelen kutusu: kabul ettiği bütün SMS ve email'ler (giriş istemez; yerelde çalışan sahte bir servis) |

**Demo giriş:** `marketer@example.com` / `password` (`backend/.env` içindeki `DEMO_USER_EMAIL` ve `DEMO_USER_PASSWORD`).

### Metrik token'ı

`/metrics` yalnızca `Authorization: Bearer <METRICS_TOKEN>` başlığı olan isteklere cevap verir (D-61, D-85). Uygulama
ve Prometheus token'ı aynı compose değişkeninden alır; varsayılanı `local-metrics-token`'dır:

```sh
curl -H "Authorization: Bearer local-metrics-token" http://localhost:8080/metrics
```

Değiştirmek için `METRICS_TOKEN`'ı kabukta ya da `compose.yaml`'ın yanındaki bir `.env` dosyasında tanımlayın, sonra
`docker compose up -d app prometheus` çalıştırın.

### Claude ya da sahte LLM

Backend varsayılan olarak sahte bir LLM kullanır (`LLM_DRIVER=fake`); böylece her şey API key olmadan çalışır. Sahte
LLM, brief'teki basit kalıplardan (şehir adları, "kadın" / "erkek", "sepet", "son N gün", yaş aralıkları, kategori kelimeleri) bir kural
üretir, "%15" ya da "3 al 2 öde" gibi bir indirimi okur ve bunu varsayımlarda belirtir. SMS ve email metinlerini, brief'teki "%30" gibi bir indirimi kullanarak bir
şablondan yazar. Cevabını küçük parçalar halinde akıtır; parçalar arasındaki bekleme `LLM_FAKE_STREAM_DELAY_MS` ile
ayarlanır.

Claude'u kullanmak için `backend/.env` içinde şunları ayarlayın:

```env
LLM_DRIVER=anthropic
ANTHROPIC_API_KEY=sk-ant-...
```

Model `claude-sonnet-5-5` (`ANTHROPIC_MODEL`), effort `medium` (`ANTHROPIC_EFFORT`). Claude yolu, HTTP katmanı
sahtelenmiş testlerle kapsanıyor ve 2026-12-02'de bir kez canlı API'ye karşı çalıştırıldı: bir brief ilk denemede
geçerli bir kurala dönüştü (yaklaşık 4.100 girdi ve 600 çıktı token'ı, 10 sn); SMS 3 alıcı için uzun kaldığından bir
düzeltme denemesinden sonra geçti, email hemen geçti. Bu deneme Claude'un bir yer tutucuya ek getirdiğini de gösterdi;
bu artık reddediliyor (D-80). API kullanımı Claude.ai aboneliğinden ayrı faturalandırılır ve Claude Console'dan
karşılanır.

### Sahte sağlayıcı

SMS ve email'ler gerçek kişilere değil, sahte bir sağlayıcı servisine gider (D-02, D-83). Bu servis gerçek bir
sağlayıcının hatalarını (hız sınırı, 5xx, timeout, geçersiz alıcı) küçük oranlarda taklit eder. Hatasız bir sunum için
`backend/.env` içinde `MOCK_PROVIDER_FAILURES=off` ayarlayın. Taklit edilen gecikme `MOCK_PROVIDER_LATENCY_MS` ile
ayarlanır (varsayılan `30-200`).

Bir hatanın nasıl ele alındığını göstermek için bir alıcıya dönülecek sonuçlar sıraya konabilir. Örneğin önce hız
sınırı, sonra başarı:

```sh
curl -X POST http://localhost:8081/mock/scenarios -H "Content-Type: application/json" \
  -d '{"to": "+905551112233", "outcomes": ["rate_limited", "accepted"]}'
```

Sonuçlar:
- `accepted`, `invalid_recipient`, `rate_limited`, `unavailable`
- `server_error_before_store`, `server_error_after_store`
- `timeout_before_store`, `timeout_after_store`

`DELETE /mock/scenarios` sırayı temizler.

### Gönderim hızı

Her kanal saniyede en fazla `DELIVERY_RATE_PER_SECOND` mesaj gönderir (varsayılan 50, toplamda 100; kanal başına en
fazla 100). Sınır tüm kampanyalar için ortaktır (D-12, D-84). Gönderimler eşit aralıklarla dağıtılır; bu yüzden hiçbir
saniye bu sayıyı aşmaz. Değeri `backend/.env` dosyasında değiştirip `horizon` ve `scheduler` servislerini yeniden
başlatın.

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

Belirli bir hatayı göstermek için onaydan önce bir telefon numarası için sıraya koyun (bkz.
[Sahte sağlayıcı](#sahte-sağlayıcı)); hatasız bir demo için `backend/.env` içinde `MOCK_PROVIDER_FAILURES=off`
yapıp `mock-provider` servisini yeniden başlatın.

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
| Müşteriler | 5.000 (`SEED_CUSTOMERS`): Türkçe isimler, yaklaşık %5'i bilerek uzun; cinsiyet (kadın / erkek); `@example.com` email adresleri; SMS ve email izinleri; müşterilerin çoğunda telefon kullanım profili |
| Ürünler | 7 kategoride 184 ürün, Türkçe adlar ve TL fiyatları. Görseller harici bir CDN'deki (DummyJSON) webp dosyaları |
| Davranış | Yaklaşık 120 günlük ürün görüntüleme ve sepete ekleme olayları, ayrıca kalemleriyle siparişler. Her müşterinin bir profili var: rastgele gezinen, sadece bakan, sepette birden çok ürün bırakan, sepetinin bir kısmını ya da hepsini alan, aynı ürünü tekrar tekrar sepete ekleyen, sadık alıcı, 60 gündür sessiz, tek kategoriye bağlı, pahalı ürünü sepette bırakan |

Miktarı değiştirmek için `backend/.env` içinde `SEED_CUSTOMERS` değerini değiştirip `make fresh` çalıştırın. 5.000
müşteriyle seed yaklaşık 30 saniyede yaklaşık 77.000 davranış olayı ve 7.200 sipariş yazar. Seed tek bir transaction
içinde çalışır: yarıda durursa geride hiçbir şey kalmaz ve bir sonraki açılış yeniden seed eder. Ürün görselleri için
internet gerekir; internet yoksa görseller görünmez, geri kalan her şey çalışır.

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

Gönderim paneli `GET /api/dashboard`'u her saniye sorgular; Prometheus `/metrics`'i okur (D-14, D-85).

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
    Gövdede değişmiş bir `brief` varsa kural ondan okunur ve brief yalnızca o kuralla birlikte kaydedilir (D-87);
    değişiklikten önce kaydedilmiş içerik `brief_changed` ile işaretlenir.
  - `PUT /api/campaigns/{id}/segment` elle düzenlenmiş bir kuralı kaydeder ve Claude'un varsayımlarını temizler (D-87); `GET /api/campaigns/{id}` kampanyayı döndürür;
    `GET /api/campaigns` kampanyaları en yeniden eskiye, sayfa başına 20 tane listeler.
  - Her LLM çağrısı token, süre ve doğrulama hatalarıyla birlikte `llm_calls` tablosuna yazılır.
- Kampanya linkleri (D-79): metinlerde `{{link}}` bulunur; backend onu her alıcı için doldurur. Claude link hedefini
  kuralla birlikte önerir:
  - `product`: alıcının sepette bıraktığı, yoksa görüntülediği ve satın almadığı ürün
  - `cart`, `category` ya da `home`
  - `custom`: pazarlamacının girdiği, mağazanın adresinde ya da `CAMPAIGN_LINK_HOSTS` içinde olması gereken bir adres

  `PUT /api/campaigns/{id}/link` hedefi değiştirir. Linkler `SHOP_URL`'deki sahte mağazayı gösterir.
- Kampanya indirimi (D-92): Claude ürünlerdeki indirimi de brief'ten okur: yok, yüzde indirim (1-90) ya da "X al Y öde"
  (X en fazla 10). `PUT /api/campaigns/{id}/offer` onaya kadar bunu değiştirir. Email'deki ürün kartları indirimi
  gösterir: üstü çizili eski fiyat ve "%N" rozetiyle indirimli fiyat ya da çapraz bir "3 AL 2 ÖDE" şeridi.
- İçerik üretimi (D-80, D-81):
  - `POST /api/campaigns/{id}/contents/{sms|email}/generate` kanalın metinlerini LLM ile yazar ve Server-Sent Events
    olarak akıtır: `attempt`, `delta` parçaları, ardından `done` ya da `error`.
  - SMS içeriği tek bir metindir. Email içeriği konu, preheader, başlık, 1–3 paragraf ve düğme metninden oluşur; HTML'i
    backend kendi şablonundan kurar.
  - Metinler `{{first_name}}`, `{{last_name}}`, `{{city}}` ve SMS'te `{{link}}` kullanabilir. HTML, URL, bilinmeyen yer
    tutucular ve bir yer tutucuya getirilen ekler (`{{city}}'deki` gibi) reddedilir.
  - SMS metni (160) ve email konusu (80), kişiselleştirme sonrası her alıcı için kontrol edilir. Örneğin: 8 alıcıda
    sınır aşılıyor, en uzun 167 karakter, 7 karakter kısaltın. Geçmeyen cevap LLM'e bir kez geri gönderilir.
  - `PUT /api/campaigns/{id}/contents/{channel}` düzenlenmiş metinleri aynı kontrollerden sonra kaydeder.
  - `POST .../contents/{channel}/preview` kaydedilmemiş metinleri bir örnek alıcı için doldurur (varsayılan en uzun
    isim) ve her alıcıyı kontrol eder. SMS metninin ve email konusunun kişiselleştirme sonrası en uzun uzunluğunu da
    döndürür.
  - `GET .../contents/email/preview` kayıtlı email'i HTML olarak döndürür. Uygulamanın kendi sayfaları içindir: oturum
    yalnızca frontend'den gelen isteklerde geçerlidir.
  - Seçilen her kanalın içeriği olunca kampanya `content_ready` olur.
- Türkçe pazarlamacı ekranları (Element Plus ile Vue 3); 360 px genişlikten itibaren telefonda ve masaüstünde kullanılabilir (D-78):
  - Yerleşim (D-88): 1024 px'ten itibaren bir adımda bir ana sütun ve görünür kalan bir yan panel bulunur (2. adımda
    kitle büyüklüğü, 4. adımda onay ya da gönderim durumu). Her adımın düğmeleri ekranın altındaki bir çubuktadır;
    ilerleten düğme büyük ana düğmedir. 1024 px'in altında panel ana sütunun ardından gelir.
  - Tema (D-89): açık gri sayfa ve beyaz kartlar üzerinde tek vurgu rengi olarak turuncu (`#f27a1a`): ana düğmeler,
    seçili kanal, aktif sekme ve önemli rakamlar. Durumlar hap şeklindedir. Tema `frontend/src/assets/theme.css`'tedir.
  - Giriş ve kampanya listesi: ad, kanallar, durum ve oluşturulma tarihi (masaüstünde tablo, telefonda kartlar).
  - 1. adım: brief, isteğe bağlı ad ve kanallar. Kaydedince kampanya oluşur ve kural üretimi başlar.
  - 2. adım: Türkçe cümlelerle kural, LLM'in varsayımları, kuralı sahte LLM yazdıysa bir etiket ve kitle
    büyüklüğü; seçilen her kanal için kitlenin ne kadarının o kanala izin verdiğini gösteren bir halka. LLM hataları, tekrar deneme ya da kuralı elle kurma seçeneğiyle gösterilir.
  - Kural düzenleyici: 3 seviyeye kadar grup ve kataloğun koşulları. Her değişiklikten 400 ms sonra backend kuralı
    kontrol edip kitleyi sayar; sorunlar ait oldukları koşulun yanında gösterilir ve kural geçerli olana kadar
    kaydedilemez. Düzenlerken canlı kitle yan panelde, kaydetme düğmeleri ekranın altında görünür kalır. Elle düzenlenmiş bir
    kuralı yeniden üretmeden önce onay istenir. "İçeriğe geç" 3. adımı açar.
    Varsayımlar kuralın altında, kitle büyüklüğü yan panelde gösterilir.
  - "Kuralı düzenle" brief'i de düzenlenebilir yapar (D-87). Değişmiş bir brief kaydedilince Claude ondan yeni kural,
    varsayımlar ve link okur; elle yapılan değişiklikler kaybolacaksa önce onay istenir. Yalnızca kural değiştiyse kural
    kaydedilir ve Claude'un varsayımlarının neden kaldırıldığı açıklanır. Brief değişmeden önce yazılmış içerik, yeniden
    üretilene ya da düzenlenip kaydedilene kadar 3. adımda bir uyarıyla gösterilir.
  - 3. adım, içerik (D-82, D-88):
    - Her kanalın kaydedildi, kaydedilmedi ya da eksik diye işaretlenen kendi sekmesi vardır; link hedefi sekmelerin
      üstünde tek satırdır. Gizli bir sekme düzenlemelerini ve süren üretimi korur.
    - 2. adımdan gelince eksik kanallar paralel üretilir ve metin Claude yazdıkça görünür: SMS bir telefon balonunda,
      email alanlarıyla. Claude yazarken yalnızca yazılan metin görünür; düzenleyici, önizlemesi, link satırı ve adım
      çubuğu, yazılan metnin ilk kontrolü gelince birlikte görünür.
    - İki deneme de başarısız olursa Claude'un son cevabı, sorunları işaretlenmiş olarak düzenleyiciye yüklenir.
    - SMS metni ve email alanları düzenlenebilir; yer tutucular düğmelerle imlecin olduğu yere eklenir. Her
      değişiklikten 400 ms sonra backend bütün alıcıları kontrol eder. Düzenleyici örnek alıcının mesajını, şablon
      uzunluğunu ve kişiselleştirme sonrası en uzun uzunluğu sınırıyla (160 ya da 80) gösterir. Sorunlar ait oldukları
      alanın yanında görünür.
    - Email, backend'in HTML'iyle önizlenir; telefonda form ve önizleme iki sekmedir.
    - Email, alıcının sepette bıraktığı ürünleri gösterir (D-23): en son üçü görsel, ad ve fiyatla, her biri kendi ürün
      sayfasını açar; kalanlar için bir "+N ürün daha" kartı vardır. Onay, alıcı başına en fazla on ürünü sabitler.
    - Kaydetme kanal başınadır ve yalnızca kontrol geçerse yapılabilir. Düzenlenmiş metni yeniden üretmeden önce onay
      istenir.
    - Link hedefi (ürün sayfası, sepet, kategori sayfası, ana sayfa ya da özel adres) burada seçilir; kaydedilince her
      kanal yeniden kontrol edilir.
    - Email seçiliyse linkin altındaki "İndirim" satırı ürün kartlarında görünen indirimi belirler (D-92); kaydedilince
      önizleme yeniden oluşturulur.
  - 4. adım, kontrol ve onay (D-82, D-84):
    - Kampanya, kitle, link, indirim ve kuralın özeti; her kanalın kayıtlı içeriğinin bütün alıcılara göre son kontrolü ve
      örnek mesaj.
    - Gönderim ayarları: hemen ya da bir tarih ve saatte, ve sessiz saatler (varsayılan 22:00–09:00, Türkiye saati).
      Plan, gönderimin ne zaman başlayacağını ve sessiz saatlerin onu kaydırıp kaydırmadığını gösterir.
    - "Onayla ve zamanla" önce onay ister ve her kanalın kontrolü geçince aktiftir. Onay engellenirse sorunlar
      alanlarıyla listelenir.
    - Onaydan sonra sayfa her saniye güncellenen gönderim kartını gösterir: ilerleme, kanal başına halka ve duruma göre sayılar,
      başlangıç ve son gönderim zamanı ve "Gönderimi iptal et". Kitle ve içerik adımları salt okunur açılır.
  - Adım çubuğu, kampanyanın durumunun izin verdiği adımları açar. Liste, içeriği hazır ya da onaylanmış kampanyayı
    kontrol adımında, diğerlerini kitle adımında açar.
  - "Gönderim paneli" (D-85), üst menüde "Kampanyalar"ın yanında, her saniye güncellenir:
    - SMS ve email: saniye başına gönderilen mesaj ve sınır, duruma göre bütün mesajlar ve sonuçlanan mesajların ne
      kadarının gönderildiğini ortasında yazan bir sonuç halkası.
    - Sistem durumu: veritabanı, Redis, Horizon, zamanlayıcının son çalışması ve kuyruk başına işçiler.
    - Son onaylanan kampanyalar: sonuç halkası, kanal başına sayılar, başlangıç ve bitiş zamanı, mesajların neden
      gönderilemediği ve kartın sol altında kampanyaya giden bağlantı. Başarısız sayılar kırmızıdır; kırmızı
      "Gönderilemeyenler" kutusu kampanyanın kimlere gitmediğini açar: ad, adres, kanal, sebep, deneme ve zaman, sayfa
      başına 20 (D-90).
    - "Başarısızları yeniden dene" önce onay ister ve denemeleri biten mesajları yeniden dener. Aynı düğme kampanyanın
      gönderim kartında da var.
    - Bir not, tıklama, dönüşüm ve gelirin henüz izlenmediğini söyler.
- Sahte SMS ve email sağlayıcısı (D-83), http://localhost:8081 adresinde ayrı bir servis:
  - `POST /v1/sms` ve `POST /v1/email` bir `Idempotency-Key` ister. Tekrarlanan bir anahtar ilk cevabı döner ve
    hiçbir şeyi yeniden göndermez; o alıcı için bir hata taklit ediliyor olsa bile.
  - `GET /v1/messages/{key}` bir mesajın kabul edilip edilmediğini söyler.
  - Yukarıda anlatılan taklit edilen hatalar ve sıraya konan senaryolar.
  - Gelen kutusu sayfası, kabul edilen mesajları kanala ve kampanyaya göre listeler ve email'leri alıcıya ulaşacağı
    haliyle gösterir. Her mesajda, uygulamanın metadata'da gönderdiği kampanya ve alıcı adı ile adres görünür.
- Uygulamadaki sağlayıcı adaptörü:
  - Her cevabı gönderildi, reddedildi, hız sınırı, gönderilmedi ya da belirsiz olarak okur. 500 ya da timeout
    belirsizdir, çünkü sağlayıcı mesajı zaten almış olabilir.
  - Belirsiz bir denemeden sonraki deneme, yeniden göndermeden önce sağlayıcıya sorar; böylece bir mesaj asla iki kez
    gönderilmez.
- Onay, zamanlama ve gönderim (D-84):
  - `POST /api/campaigns/{id}/plan`, verilen ayarlarla (`mode` `immediate` ya da `scheduled`, `starts_at`,
    `quiet_start`, `quiet_end`) gönderimin ne zaman başlayacağını ve sessiz saatlerin onu kaydırıp kaydırmadığını
    döner. Hiçbir şey kaydedilmez.
  - `POST /api/campaigns/{id}/approve` aynı ayarlarla tek bir transaction'da çalışır:
    - İçeriği bir kez daha bütün alıcılara göre kontrol eder; sınırı aşan bir metin onayı `approval_blocked` ile
      engeller.
    - Alıcıları ve ürünlerini sabitler, her alıcı ve kanal için bir mesaj oluşturur ve kampanyayı kilitler.
    - Yeniden onaylamak hiçbir şeyi değiştirmez.
  - Onaydan sonra kural, içerik ve link uçları `campaign_locked` döner.
  - `POST /api/campaigns/{id}/cancel`, henüz sağlayıcıya iletilmemiş mesajları iptal eder. İptal edilen kampanyadan
    hiçbir şey yeniden gönderilmez; son denemesi belirsiz olan mesaj önce sağlayıcıya sorulur ve gönderildi ya da
    iptal edildi olarak kapatılır.
  - `GET /api/campaigns/{id}/deliveries/summary` mesaj sayılarını duruma göre, kanal bazında ve toplamda döner.
  - `GET /api/campaigns/{id}/deliveries/not-sent?channel=&page=` başarısız olan ya da atlanan mesajları alıcısı ve
    sebep koduyla listeler (D-90).
  - Scheduler her saniye zamanı gelen mesajları `sms` ve `email` kuyruklarına taşır. Horizon işçileri onları gönderir:
    - Belirsiz bir denemeden sonra önce sağlayıcıya sorulur; sağlayıcıda zaten olan mesaj gönderilmiş sayılır.
    - İzin ve sınır, göndermeden hemen önce yeniden kontrol edilir; izni olmayan mesaj atlanır, artık sınırı aşan
      mesaj başarısız olur, asla kısaltılmaz.
    - Hız, her kanalda eşit aralıklarla dağıtılır.
    - 429, `Retry-After` kadar bekler. Diğer hatalar yaklaşık 5 sn, 20 sn, 1 dk, 3 dk ve 10 dk sonra, en fazla 5
      denemeyle yeniden denenir.
    - Yeniden denemeler ve geç çalışan işler kampanyanın sessiz saatlerine uyar ve bitişlerini bekler.
  - Geliştirme ortamında ölçülen bir denemede 707 mesaj yaklaşık 20 saniyede gönderildi. Hiçbir saniye sınırı aşmadı ve
    sağlayıcı her mesajı tam bir kez aldı.
  - 5.000 müşteriyle yapılan bir denemede 7.007 mesaj 2,2 saniyede onaylandı ve sahte sağlayıcının hızıyla sınırlı
    olarak 170 saniyede gönderildi. Hiçbir kanal bir saniyede 38 mesajı geçmedi, kuyruklarda en fazla yaklaşık 100 mesaj
    bekledi, sağlayıcı her mesajı bir kez aldı; gönderim sürerken gönderim paneli ve `/metrics` 0,4 saniyenin altında
    cevap verdi.
- İzleme (D-85):
  - Yukarıda anlatılan `/health/ready` ve `/metrics`. Metrikler arasında sonuca göre sağlayıcı istekleri ve süreleri,
    kanal ve duruma göre mesajlar, kuyruğa alınmayı bekleyen mesajlar, kuyruk uzunlukları ve işçiler, zamanlayıcının
    son çalışması, duruma göre kampanyalar ve token'larıyla LLM çağrıları var. Adlar `scc_` ile başlar.
  - Prometheus bunları her 5 saniyede okur; örneğin arayüzündeki `rate(scc_provider_requests_total[1m])` sorgusu kanal
    ve sonuca göre gönderim hızını gösterir.
  - `GET /api/dashboard`, gönderim paneli tarafından her saniye sorgulanır: kanal başına gönderim hızı ve sınır,
    duruma göre mesajlar, sistem durumu ve son onaylanan 20 kampanya, sayıları ve mesajların neden gönderilemediğiyle
    birlikte.
  - `POST /api/campaigns/{id}/retry-failed`, denemeleri biten mesajlara sessiz saatlerin dışında yeni bir tur verir;
    belirsiz olan önce sağlayıcıya sorulur. Kalıcı hatalar (geçersiz alıcı, sınırı aşan metin, izin yok) yeniden
    denenmez.
- Testler: 200 backend testi ve 120 frontend testi.

## Henüz yapılmayanlar

- Bilinen sınır: Docker Desktop for Windows'ta sahte sağlayıcı toplamda saniyede yaklaşık 60 mesaj alıyor (ölçüldü);
  bu, kanal başına saniyede 50 mesajlık varsayılan gönderim sınırından düşük. Gönderim bu durumda sağlayıcıyla
  sınırlanır: makinenin yüküne göre kanal başına saniyede yaklaşık 15–30 mesaj ölçtük. Geliştirme ortamının sınırı
  olarak kabul edildi (D-83)
- Gönderim panelinde tıklama, dönüşüm ve gelir: tıklama takibi gerektirir (P4, D-47)
- Grafana: planlanmadı; Prometheus'un kendi arayüzü kullanılır (D-57)
- MVP'den sonrası için planlananlar: çoklu gönderim, demo zaman hızlandırmasıyla birlikte planlayıcı (D-34), ürün
  bloğu, satın alanların atlanması, tıklama takibi, davranış simülatörü (P1–P6)
- `make` Windows'ta varsayılan olarak yok; orada "make olmadan" sütunundaki komutları kullanın

Planın tamamı [DECISIONS.tr.md](DECISIONS.tr.md) dosyasında (D-50).

## Dokümanlar

| Dosya | İçerik |
|---|---|
| [DECISIONS.tr.md](DECISIONS.tr.md) | Kararlar ve gerekçeleri |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Ortak kurallar ve git akışı |
| [CLAUDE.md](CLAUDE.md) | AI asistanı için talimatlar |
