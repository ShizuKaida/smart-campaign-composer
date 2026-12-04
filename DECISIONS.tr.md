# Kararlar

**Dil:** Türkçe · [English](DECISIONS.md)

Bu dosya, geliştirme sırasında birlikte netleştirdiğimiz kararları ve gerekçelerini içerir.
Yalnızca onaylanmış kararlar "Kabul edildi" olarak yazılır. Konuşulan ama henüz karar verilmemiş
konular en alttaki **Açık konular** listesindedir. İngilizce versiyonu `DECISIONS.md`; iki versiyon birlikte güncellenir.

---

## D-01: Teknoloji: Vue frontend, Laravel backend

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Frontend Vue, backend PHP/Laravel ile geliştirilir.

**Neden:** Laravel'de önceki deneyim var. Bir haftalık sürede bilinen bir framework ile ilerlemek riski azaltır.

---

## D-02: Gerçek kişilere gönderim yapılmaz

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Sahte (seed edilmiş) kullanıcılar ve mock bir gönderim servisi kullanılır.

**Neden:** Geliştirme ve demo sırasında gerçek kişilere SMS veya email gitmemeli.

---

## D-03: LLM entegrasyonu API key olmadan çalışır ve test edilir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Geliştirme ve testler gerçek API key olmadan, mock bir LLM ile çalışır.

**Neden:** Case gereksinimi. Ayrıca geliştirme sırasında key'e ve API maliyetine bağımlı kalmamak.

---

## D-04: Segment kuralları genel (dinamik) bir yapıyla ifade edilir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Kural yapısı örnek brieflere özel tasarlanmaz. Farklı kitle tanımları aynı yapıyla
ifade edilebilmelidir. Örneğin "son 30 günde hiç satın alma yapmamış" ile "sepete eklediği ürünü
sonradan satın almamış". Claude'un ürettiği kural backend'de doğrulanır, doğrudan SQL olarak çalıştırılmaz.

**Neden:** Pazarlama ekibinden çok farklı briefler gelebilir. Sistem sadece bilinen örnekler için çalışmamalı.

**Not:** Kural formatının ayrıntıları D-29'da.

---

## D-05: Segment kuralı elle düzenlenebilir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Pazarlamacı, Claude'un ürettiği segment kuralını arayüzden elle değiştirebilir.

**Neden:** Kural, pazarlama ekibinin hazırladığı kampanyanın türüne göre ya da anlık bir kararla değişebilir.

---

## D-06: Kanal seçimi pazarlamacıda; LLM yalnızca seçilen kanallar için içerik üretir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Kampanya yalnız SMS, yalnız email ya da ikisiyle birden gönderilebilir. Kanal seçimi
içerik üretiminden önce yapılır. Claude yalnızca seçilen kanal(lar) için metin üretir.

**Neden:** Kullanılmayacak bir kanal için LLM çalıştırmak gereksiz maliyet ve bekleme süresi demek.

---

## D-07: Karakter sınırı kişiselleştirme sonrası kontrol edilir

**Durum:** Kabul edildi · 2026-11-28

**Karar:**
- Pazarlamacı metni düzenlerken örnek bir alıcıyla önizleme ve karakter sayısı gösterilir.
- Onay sırasında SMS alacak bütün kullanıcılar için kişiselleştirilmiş metin kontrol edilir.
- Sınırı aşan varsa onay engellenir ve anlaşılır bir mesaj gösterilir. Örnek:
  > "Bu SMS, kişiselleştirme sonrası 8 alıcıda 160 karakteri aşıyor. En uzun mesaj 167 karakter. Metni en az 7 karakter kısaltın."
- Aynı kontrol ve aynı mesaj formatı email konusu için 80 karakter sınırıyla da uygulanır.

**Neden:** Ad ve soyad gibi değişkenler yerleştirildiğinde, şablon sınırın altında olsa bile bazı alıcılarda sınır aşılabilir.

---

## D-08: Kampanya 24 saat içinde birden fazla gönderime bölünebilir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Pazarlamacı aynı kampanyayı 24 saat içinde birden fazla zamanlanmış gönderimle
yollayabilir (örneğin 8 saatte bir). Aralığı pazarlamacı ayarlar. Her gönderimin içeriği farklıdır.
Metinler ve alıcılar gönderimler başlamadan önce belirlenir.

**Neden:** Aynı kampanyada birden fazla hatırlatma gerekebilir. "Aynı kişiye aynı mesaj iki kez gitmez"
kuralı gereği her gönderimin içeriği farklı olmalıdır.

**Not:** Alıcı listesi D-19'da, satın alanların atlanması D-20 ve D-27'de, zamanlama D-21, D-22, D-25 ve D-26'da.

---

## D-09: Email gövdesi HTML; görsel ve link içerebilir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Email HTML olarak gönderilir. Görsel ve tıklanabilir yönlendirmeler içerebilir. Örneğin
alıcının sepete ekleyip sipariş etmediği ürünün görseli maile eklenebilir.

**Neden:** Daha dikkat çekici olur ve kullanıcıyı yönlendirmede daha etkilidir.

**Not:** HTML'in üretim yöntemi D-32'de.

---

## D-10: Teslim ve çalıştırma biçimi

**Durum:** Kabul edildi · 2026-11-28

**Karar:**
- Frontend, seed ve mock provider dahil tüm sistem `docker compose up` ile başlar.
- Testler `make test` ile çalışır.
- `README.md`: kurulum, kısa mimari özeti, gerçekten çalışan komutlar ve mevcut özellikler. Eksik kalanlar açıkça belirtilir.
- `DECISIONS.md`: yalnızca netleşmiş kararlar ve gerekçeleri. Geliştirme boyunca güncel tutulur.

**Neden:** Case teslim gereksinimi.

---

## D-11: Veritabanı: PostgreSQL

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Uygulama veritabanı PostgreSQL.

**Neden:** Segment kuralları ve içerikler JSONB olarak saklanıp sorgulanabilir. Aynı kayıt iki kez
oluşmadan eklenebilir (`ON CONFLICT`), koşullu sayım (`FILTER`) ve kısmi unique index desteği var.
MySQL de çalışırdı ama JSON ve kısmi index tarafı daha zayıf.

---

## D-12: Kuyruk: Redis + Laravel Horizon

**Durum:** Kabul edildi · 2026-11-28 · Güncellendi 2026-11-30 (kanal başına varsayılan sınır 50, eşit aralık, D-84)

**Karar:** Gönderimler Redis kuyruğu üzerinden, her kanal için ayrı kuyrukta işlenir. Worker'lar Horizon ile
yönetilir. Kanal başına saniyede en fazla 100 mesaj sınırı, gönderimleri eşit aralıklarla dağıtan Redis tabanlı bir
rate limiter ile uygulanır. Sınır tüm kampanyalar için ortaktır ve ayarlanabilir; varsayılanı kanal başına saniyede
50, toplamda 100 mesajdır (D-84).

**Neden:** Laravel'in Redis tabanlı rate limiter'ı saniyede 100 sınırını hazır sağlıyor. Horizon kuyruk izleme
ekranı veriyor. Veritabanı kuyruğu yüksek hacimde ve rate limit'te zayıf kalır.

---

## D-13: LLM çıktısı ekrana SSE ile akar

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Üretilen SMS ve email içeriği backend'den tarayıcıya Server-Sent Events ile stream edilir.

**Neden:** Akış tek yönlü (sunucudan tarayıcıya) ve düz HTTP üzerinde çalışıyor. WebSocket ayrı bir sunucu ister, bu iş için fazla.

---

## D-14: Dashboard 1 saniyelik polling ile güncellenir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Gönderim dashboard'u durumu saniyede bir sorgulayarak günceller.

**Neden:** En az hareketli parça, kopan bağlantı sorunu yok. On binlerce satırda gruplu sayım hızlı. Canlı push gerekirse sonradan eklenebilir.

---

## D-15: Zamanlama veritabanında tutulur

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Gönderim zamanları veritabanında saklanır. Scheduler düzenli aralıklarla zamanı gelenleri kuyruğa alır.

**Neden:** İptal ve kaydırma kolay olur, Redis yeniden başlasa da plan kaybolmaz, dashboard'da görünür.
Kuyruğa gecikmeli job koymak iptal edilemez ve görünmez.

---

## D-16: Testler gerçek PostgreSQL'e karşı çalışır

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Backend testleri ayrı bir PostgreSQL test veritabanında çalışır, SQLite kullanılmaz.

**Neden:** Postgres'e özgü sorgular kullanılacak. SQLite'ta geçip gerçek veritabanında kırılan testler olur.

---

## D-17: Tek docker compose dosyası

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Tek bir compose dosyası kullanılır. Bir `init` servisi bağımlılıkları kurar, migration'ları çalıştırır,
veritabanı boşsa seed yapar. Ardından app, worker, scheduler, frontend, postgres ve redis kalkar.
Kaynak kod container'a mount edilir. `vendor` ve `node_modules` Docker volume'da tutulur.

**Neden:** Geliştirici makinesinde ve değerlendiricinin makinesinde aynı ortam olur. Volume'lar Windows'taki
dosya paylaşımı yavaşlığını büyük ölçüde çözer.

---

## D-18: Retry ve aynı mesajın iki kez gitmesini engelleme

**Durum:** Kabul edildi · 2026-11-28 (teknik seçimlerle birlikte onaylandı) · Güncellendi 2026-11-30 (5xx ya da
timeout geçici değil belirsiz bir sonuçtur, D-83)

**Karar:** Çift gönderime karşı dört katman:
1. Her mesaj için tek satır: kampanya, gönderim, müşteri ve kanal üzerinde unique kısıt.
2. Atomik sahiplenme: bir worker mesajı yalnızca durumu uygunsa tek bir `UPDATE` ile üzerine alır. Güncelleme olmazsa job hiçbir şey yapmadan biter.
3. Provider'a mesaj kimliği idempotency key olarak gönderilir. Mock provider aynı key'i ikinci kez görünce mesajı tekrar göndermez, ilk sonucu döner.
4. Onay endpoint'i durum kontrolü ve satır kilidiyle idempotent çalışır.

Retry hata tipine göre yapılır:

| Durum | Ne yapılır |
|---|---|
| Gönderilmedi (bağlantı yok, 503) | Aynı key ile, artan ve biraz rastgele bekleme süreleriyle tekrar (≈5 sn, 20 sn, 1 dk, 3 dk, 10 dk). En fazla 5 deneme |
| Belirsiz (500, 502, 504, cevap beklenirken timeout) | Provider mesajı almış olabilir. Sonraki deneme önce provider'a mesajın onda olup olmadığını sorar (D-83): varsa gönderilmiş sayılır ve tekrar gönderilmez; yoksa ya da provider cevap veremezse aynı key ile tekrar gönderilir. Bekleme süreleri ve deneme sınırı yukarıdakiyle aynıdır; deneme hakkı biterse "belirsiz" nedeniyle `failed` olur |
| Rate limit (429) | `Retry-After` kadar beklenir, deneme hakkından düşülmez |
| Kalıcı hata (geçersiz numara veya email) | Tekrar denenmez, `failed` olur |
| Worker çöktü, mesaj `sending`'de kaldı | Zamanlanmış bir temizlik job'ı belirli süre sonra mesajı tekrar kuyruğa koyar |

Deneme sayısı veritabanında tutulur. Deneme hakkı biten mesajlar dashboard'dan yeniden denenebilir.

**Neden:** "Gönderildi ama cevap timeout'a düştü" durumunda bile tekrar denemek güvenli olmalı. Laravel'de rate
limiter'ın beklemeye aldığı job'lar da deneme hakkından düştüğü için deneme sayısını kendimiz tutuyoruz.

---

## D-19: Çoklu gönderimlerde alıcı listesi sabittir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Bir kampanyanın bütün gönderimleri, onay anında belirlenen aynı alıcı listesine gider.

**Neden:** Pazarlamacı metinleri ve alıcıları gönderimler başlamadan önce belirler (D-08).

---

## D-20: Satın alan kullanıcılar sonraki gönderimlerden çıkarılır ve pazarlamacıya bildirilir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** İlk gönderimden sonraki her gönderimden önce alıcılar tekrar kontrol edilir. Arada ürünü satın
almış olan kullanıcıya sonraki mesaj gönderilmez. Pazarlamacıya bu durum bildirilir. Örnek: "2. gönderim
sırasında X kullanıcı ürünleri satın aldığı için mesaj gönderilmedi."

**Neden:** Satın almış kişiye hatırlatma göndermek gereksiz ve kötü bir deneyim.

**Not:** Mekanizma D-27'de, "satın aldı" tanımı D-28'de.

---

## D-21: Gönderim zamanlama modları

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Pazarlamacı kampanya için şu modlardan birini seçer:
- **Hemen:** onaydan hemen sonra başlar.
- **Planlı:** ileri bir tarih ve saatte başlar.
- **Kullanım saatine göre:** her kullanıcıya, telefonunu en çok kullandığı saat aralıklarında gönderilir.

Kullanıcıların telefon kullanım saatleri veritabanında dummy veri olarak bulunur. Gönderimler arası aralığı
pazarlamacı serbestçe ayarlar.

**Neden:** Mesajın kullanıcının telefona baktığı saatlerde gitmesi görülme ihtimalini artırır. Seçim kampanyanın
türüne göre pazarlamacıya bırakılır.

**Not:** Planlayıcının çalışma biçimi D-25'te.

---

## D-22: Gece saatlerinde gönderim yapılmaz

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Gönderim aralıkları kullanıcıların uyuduğu saatlere denk gelmemelidir. Gece vakitlerinde gönderim
yapılmaz; bunun için ya bir gündüz penceresi ya da kullanıcıların telefon kullanım alışkanlıkları kullanılır.

**Neden:** Gece giden bildirim görülmeyebilir ve kullanıcıyı rahatsız eder.

**Not:** Sessiz saat varsayılanı D-25'te, 24 saat sınırıyla çakışma D-26'da.

---

## D-23: Emailde ürün gösterimi

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Emailde alıcının sepette bırakıp almadığı ürünlerden 3 tanesi gösterilir. 3'ten fazlaysa kalanlar
bulanık bir "+N ürün" kartıyla belirtilir. Şimdilik en fazla 10 ürün dikkate alınır.

**Neden:** Ürünü görsel olarak göstermek dikkat çeker ve kullanıcıyı yönlendirir. Bulanık kart, sepette
daha fazla ürün olduğunu maili kalabalıklaştırmadan gösterir.

**Not:** "+N ürün" görseli için şimdilik örnek görsel kullanılır (D-35).

**Yapıldı (2026-12-04):**
- Ürünler, segmentin ilgi penceresi ve ürün filtreleri içinde sepete eklenip sonradan alınmayanlardır (linkle aynı
  okuma, D-79), en son eklenen önce. Link bir ürünü açıyorsa o ürün listenin başındadır. Onay alıcı başına en fazla onunu
  `campaign_recipients.product_ids` alanına yazar (D-41).
- Email ilk üçünü görsel, ad ve fiyatla gösterir; her biri kendi ürün sayfasını açar, linki backend kurar (D-32).
  Kalanlar görselsiz, turuncu bir "+N ürün daha" kartında sayılır, çünkü bulanık görsel hâlâ ertelenmiş durumda (D-35).
  Kartlar ortalanır: yan yana dizilir, grup olarak ortalanır; 600 px'lik bir email'e de telefona da sığar.
- Email şablonu artık `email-v3`'dir (D-41).
- **Değişti (2026-12-04):** kartlar kampanyanın indirimini gösterir (D-92); şablon artık `email-v4`'tür.

---

## D-24: Tıklamalar sayılır; kampanya verimliliği dashboard'dan izlenir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Mesajlardaki linklere yapılan tıklamalar kaydedilir. Pazarlamacı kampanyanın verimliliğini dashboard'dan takip eder.

**Neden:** Pazarlamacı hangi kampanyanın ve hangi gönderimin işe yaradığını görebilmeli.

**Not:** Takip mekanizması ve metrikler D-47'de.

---

## D-25: Her alıcı için ayrı gönderim zamanı

**Durum:** Kabul edildi · 2026-11-28

**Karar:**
- Planlayıcı her alıcının her mesajı için ayrı bir gönderim zamanı hesaplar. 1. mesaj, başlangıçtan sonraki ilk
  uygun anda gider. Sonraki mesajlar, o kişinin bir önceki mesajından en az belirlenen aralık kadar sonraki ilk uygun anda gider.
- "Uygun an" moda göre değişir:
  - Hemen / Planlı: sessiz saatlerin dışı. Varsayılan 22:00–09:00, pazarlamacı değiştirebilir.
  - Kullanım saatine göre: kişinin en aktif 3 saat diliminden sessiz saat dışında kalanlar. Kullanım verisi olmayan kişide gündüz saatleri.
- Her mesajın zamanı veritabanında tutulur. Scheduler birkaç saniyede bir zamanı gelenleri kuyruğa alır.
- Onaydan önce plan önizlemesi gösterilir: her gönderimin saatlere dağılımı, sessiz saate denk geldiği için kayan kişi sayısı, toplam süre.
- Seed verisinde her kullanıcıya bir telefon kullanım profili atanır (sabahçı, öğlenci, akşamcı, gece kuşu gibi kalıplar, biraz rastgelelikle). Herkes Türkiye saatindedir.

**Neden:** Sessiz saatler ve kullanım saatleri kişiden kişiye değiştiği için tek bir gönderim saati yetmez.
Planlayıcı sadece girdilerden saat hesaplayan bir fonksiyon olduğu için kolay test edilir.

---

## D-26: Toplam süre 24 saati aşarsa uyarı gösterilir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Sessiz saatlere kayma nedeniyle kampanyanın toplam süresi 24 saati aşarsa mesajlar atlanmaz.
Önizlemede uyarı gösterilir, ne yapılacağına pazarlamacı karar verir (örneğin aralığı kısaltır).

**Neden:** Mesajı sessizce atlamak erişimi düşürür. Karar kampanyanın sahibinde olmalı.

---

## D-27: Satın alanların atlanması: mekanizma

**Durum:** Kabul edildi · 2026-11-28

**Karar:**
- 2. ve sonraki mesajlar gönderilmeden hemen önce kişinin satın alma yapıp yapmadığı kontrol edilir. Yaptıysa mesaj atlanır.
- Dashboard'daki gönderim kartında bildirim gösterilir. Örnek: "2. gönderim: 37 kullanıcı ürünü satın aldığı için atlandı."
  Gönderim başlamadan önce de canlı gösterilir: "Şu ana kadar 37 kişi satın aldı, sonraki gönderimde atlanacak."
- Mesajı aldıktan sonraki 48 saat içinde yapılan satın alma, kişinin aldığı son mesaja (gönderim ve kanal) yazılır.
- Kontrol kampanya türüne uygun olmalıdır. Sistem yalnızca satın alınmayan ürün kampanyalarına göre tasarlanmaz.

**Neden:** Satın almış kişiye hatırlatma gitmemeli. Aynı veri kampanya verimliliğinin ölçümünde de kullanılır.

**Not:** Kampanya türüne göre kontrol D-37'de (kampanya hedefi).

---

## D-28: Kampanya ürünleri kullanıcı davranışından türetilir

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Kampanyalar, kullanıcının daha önce sepete eklediği veya gezdiği ürünlerden türetilen verilerle yapılabilir.
Böyle bir kampanyada "satın aldı", kişinin bu ürünlerden birini satın alması demektir.

**Neden:** Kişiye özel ürün göstermek ve dönüşümü ürün düzeyinde ölçmek.

---

## D-29: Segment kural yapısı ve alan kataloğu

**Durum:** Kabul edildi · 2026-11-28

**Karar:**
- Kural; `all` / `any` / `not` gruplarından ve üç koşul tipinden oluşan bir ağaçtır:
  - `attribute`: müşteri alanı (ör. şehir = İstanbul).
  - `event`: bir davranışın olup olmadığı, sayısı ya da toplam tutarı; filtre uygulanabilir (ör. son 30 günde satın alma yok).
  - `sequence`: A olayından sonra B olayı gerçekleşmemiş (ör. sepete eklediği ürünü sonradan almamış).
- Neyin sorgulanabileceğini **alan kataloğu** belirler: alanlar, olay tipleri, filtreler, izinli operatörler.
  Yeni bir alan kataloğa bir satır eklemek, yeni bir koşul tipi tek bir sınıf yazmak demektir.
- Sınırlar: en fazla 3 seviye iç içe grup, en fazla 20 koşul, zaman penceresi en fazla 365 gün.
- İletişim izni kuralın parçası değildir; backend her kanal için ayrıca uygular.
- Elle düzenlenen kural da Claude'un ürettiği kuralla aynı doğrulamadan geçer. Editör katalogdan beslenir, kişi sayısı canlı güncellenir.

**Neden:** Farklı briefleri tek yapıyla ifade etmek (D-04). LLM çıktısının SQL'e dönüşmeden önce sınırlı ve
doğrulanabilir bir yapıda kalması. İzin kuralın dışında olduğu için brief'teki bir ifade izin kontrolünü aşamaz.

---

## D-30: LLM çağrılarının yapısı

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Her kanal için ayrı bir LLM çağrısı yapılır. Bir kanalın bütün gönderim metinleri tek çağrıda üretilir.
Backend metinlerin birbirinin aynısı olmadığını kontrol eder.

**Neden:** Seçilmeyen kanal için çağrı yapılmaz, her kanalın kendi prompt'u ve şeması olur, tek bir kanal yeniden
üretilebilir. Metinleri birlikte gören model gerçekten farklı metinler yazar.

---

## D-31: Tek kişiselleştirme kodu

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Önizleme, onay kontrolü ve gönderim aynı kişiselleştirme kodunu kullanır. Editörde örnek alıcı olarak
"en uzun isimli alıcı" seçilebilir.

**Neden:** Önizleme, onay kontrolü ve gönderim metni aynı kodla üretilir. Sınır sorunu onaya gelmeden görülür.

**Not:** Ürün seçimi onayda sabitlenir, isimler ise gönderimde güncel veriden okunur (D-41). İsim onay ile gönderim
arasında değişirse giden metin önizlemeden farklı olabilir; bu yüzden son metin gönderimden hemen önce yeniden kontrol edilir.

---

## D-32: Email HTML'i backend şablonuyla üretilir

**Durum:** Kabul edildi · 2026-11-28 · Güncellendi 2026-11-29 (linkleri backend kurar, D-79)

**Karar:**
- Claude HTML yazmaz. Konu, önizleme metni, başlık, paragraflar ve buton metni gibi alanları JSON olarak üretir.
  HTML'i backend kendi şablonundan oluşturur.
- Ürün bloğu alıcının kendi verisinden gelir. Claude yalnızca bloğun kullanılıp kullanılmayacağına ve giriş cümlesine karar verir.
- Linkleri Claude uydurmaz. Her alıcının linkini backend, kampanyanın link hedefinden kurar (D-79); yalnızca özel bir
  adres pazarlamacı tarafından, kampanya başına bir kez yazılır ve izin verilen bir adreste olmalıdır.
- Ürün görselleri seed sırasında üretilir ve backend tarafından sunulur.
- Değeri olmayan her değişkenin tanımlı bir davranışı vardır (örneğin ürün yoksa blok gizlenir).

**Neden:** Email programlarında bozulmayan tutarlı bir tasarım. LLM'den script ya da bozuk HTML gelme riski olmaz.
Alanlar tek tek düzenlenip doğrulanabilir. Demo dış bir servise bağımlı olmaz.

---

## D-33: Davranış simülatörü

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Mock ortamın bir parçası olarak bir simülatör eklenir. Teslim edilen mesajların bir kısmında belli bir
gecikmeyle tıklama, tıklayanların bir kısmında satın alma üretir. Oranlar ayarlanabilir, testlerde sabit tutulur.
Mock gelen kutusundaki linklere elle de tıklanabilir; bu tıklamalar gerçek takip yolundan geçer.

**Neden:** Sahte kullanıcılar kendiliğinden tıklamaz ve satın almaz. Simülatör olmadan verimlilik ekranı ve
satın alanların atlanması demoda görünmez.

---

## D-34: Demo için zaman hızlandırma

**Durum:** Kabul edildi · 2026-11-28

**Karar:** `DEMO_TIME_SCALE` ayarı eklenir. Compose'da 60 olur (kampanya takviminde 1 saat gerçekte 1 dakika),
gerçek kullanımda 1. Plan kampanya takvimine göre hesaplanır ve gerçek zamana bu oranla sıkıştırılır.
Ekranda hızlandırma etiketi görünür.

**Neden:** Saatler süren bir kampanyanın demoda beklemeden gösterilebilmesi. Kodun geri kalanı gerçek saatle çalışmaya devam eder.

---

## D-35: "+N ürün" görseli sonraya bırakıldı

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Şimdilik örnek bir görsel kullanılır. Gerçek bulanık görselin üretimi sonra ele alınacak.

**Neden:** Acil değil; MVP'yi geciktirmemek.

---

## D-36: Önce MVP

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Önce case'in fonksiyonel gereksinimleri baştan sona çalışır hale getirilir (MVP). Sonradan eklenen
özellikler (çoklu gönderim, zamanlama modları, ürün bloğu, satın alanların atlanması, tıklama takibi, simülatör)
MVP'den sonra eklenir. Veri modeli baştan bu özellikleri taşıyacak şekilde kurulur.

**Neden:** Teslim süresi bir hafta. Zorunlu gereksinimler önce güvenceye alınır; veri modeli baştan doğru
kurulduğu için sonraki özellikler büyük değişiklik gerektirmez.

---

## D-37: Kampanya hedefi ve ürün kaynağı

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Kampanyada iki ayar bulunur. Claude bunları brief'ten segment kuralıyla birlikte önerir, pazarlamacı
değiştirebilir, backend katalogla doğrular.
- **Ürün kaynağı:** kampanyada kişiye özel ürün olup olmadığı ve nereden geldiği. Seçenekler: sepette bırakılan,
  gezilip alınmayan, ürün yok. Her alıcı için en fazla 10 ürün dikkate alınır (D-23); seçim onayda sabitlenir (D-41).
- **Hedef:** kampanyanın amacı. Hem kimin sonraki gönderimden çıkarılacağına karar verirken hem dönüşüm ölçülürken kullanılır.

| Kampanya türü | Ürün kaynağı | Hedef | Sonraki gönderimden çıkan |
|---|---|---|---|
| Sepet hatırlatması | sepette bırakılan | kampanya ürünlerinden birini almak | sepetindeki ürünü alan |
| Gezilen ürün hatırlatması | gezilip alınmayan | kampanya ürünlerinden birini almak | gezdiği ürünü alan |
| Genel indirim / geri kazanma | yok | herhangi bir satın alma | herhangi bir şey alan |
| Kategori kampanyası | yok | o kategoriden satın alma | o kategoriden alan |
| Bilgilendirme (duyuru, kargo vb.) | yok | hedef yok | kimse çıkmaz |

Pazarlamacıya gösterilen bildirim de hedefe göre yazılır. Örnek: "2. gönderim: 37 kullanıcı hedefe ulaştığı
(kampanya ürününü satın aldığı) için atlandı."

**Neden:** Kampanyalar yalnızca satın alınmayan ürünler için yapılmaz (D-27). Kimin atlanacağı ve dönüşümün
nasıl sayılacağı kampanya türüne göre değişmelidir.

---

## D-38: Sahte LLM en alt katmanda devreye girer

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Sahte LLM, LLM erişim arayüzü (`LlmClient`) seviyesinde devreye girer. Üstteki üretim, doğrulama,
düzeltme ve akış kodu testlerde gerçek haliyle çalışır. Yalnızca Claude'a giden istek taklit edilir.

**Neden:** Testler gerçek kodun davranışını doğrular. Sahte katmanda iş mantığı bulunmaz.

---

## D-39: Claude'a verilen şema ile backend doğrulaması aynı JSON Schema'dan gelir

**Durum:** Kabul edildi · 2026-11-28 · Güncellendi 2026-11-29 (tool şeması yerine structured outputs, D-71)

**Karar:** Claude'a structured output şeması olarak verilen JSON Schema ile backend'deki yapı doğrulaması aynı dosyadan
gelir. Alanın gerçekten var olup olmadığı, operatörün uygun olup olmadığı gibi anlam kontrolleri ayrıca katalogla yapılır.

**Neden:** Claude'a anlatılan yapı ile backend'in beklediği yapı hiçbir zaman ayrışmaz.

---

## D-40: Doğrulama geçmezse Claude bir kez düzeltmeyi dener

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Doğrulama hataları Claude'a geri gönderilir ve bir kez düzeltmesi istenir. İkinci denemede de geçmezse
hatalar ekranda işaretlenir ve pazarlamacı kendisi düzeltir.

**Neden:** Çoğu hata (örneğin fazla uzun bir metin) Claude tarafından kolayca düzeltilir. Sınırsız deneme ise
maliyet ve bekleme yaratır.

---

## D-41: Mesaj metni saklanmaz; onayda alıcı listesi ve ürün seçimi sabitlenir

**Durum:** Kabul edildi · 2026-11-28 (C seçeneğiyle revize edildi)

**Karar:**
- Mesaj metni gönderim anında hazırlanır, uygulamanın veritabanına kaydedilmez.
- Onay anında `campaign_recipients` tablosuna kampanya başına kişi başına bir satır yazılır: alıcı ve o kişi için
  seçilen kampanya ürünlerinin kimlikleri (en fazla 10). İsimler kopyalanmaz, gönderimde `customers` tablosundan okunur.
- Gönderim kaydı (`deliveries`) yalnızca durum, deneme bilgisi ve referansları tutar: içerik versiyonu ve alıcı.
- Gönderimde metin sabitlenmiş ürünlerle ve güncel isimle üretilir. Böylece onaydaki kontrolle aynı sonucu verir,
  retry'da da aynı metin gider.
- Metin gönderimden hemen önce son haliyle yeniden limit kontrolünden geçer. Sınırı aşarsa kesilmez veya
  değiştirilmez; gönderilmez ve nedeniyle birlikte raporlanır (kural 5). Bu yalnızca isim değişirse ya da bir kod hatasında olur.
- Hedef kontrolü (D-37) sabitlenmiş ürün listesini kullanır.
- İçerik kaydında şablon versiyonu tutulur. Şablon kodu sonradan değişse de bir mesajın hangi şablon versiyonuyla üretildiği bilinir.
- Mock provider dış bir sağlayıcıyı taklit ettiği için kendisine gelen mesajı kendi tablosunda tutar (gelen kutusu
  ve idempotency için). Uygulamanın veritabanı bu tabloyu kullanmaz.

**Neden:** Veritabanı mükerrer kayıtla dolmaz; metin de isimler de kopyalanmaz. Ürün listesi hiçbir tabloda hazır
durmuyor, olaylardan hesaplanıyor; onu kaydetmek bir kopya değil, onay anında yapılan seçimin kaydıdır. Onaylanan
mesajlar sonradan kendiliğinden düşmez ve hedef kontrolü sabit bir ürün listesine dayanır.

**Değerlendirilen seçenekler:**
- A: Her mesajın metnini saklamak. Kesin kayıt sağlar ama 20 bin müşteride yaklaşık 400 MB ham HTML eder ve şablon her mailde tekrar eder.
- B: Sadece içerik referansı tutup her şeyi gönderimde güncel veriden üretmek. En az yeri kaplar ama ürün listesi
  zamanla değiştiği için onaylanmış mesajlar gönderimde düşebilir ve hedef kontrolü belirsizleşir.

**Etkisi:** Bir müşterinin ismi onay ile gönderim arasında değişirse giden metin önizlemeden farklı olabilir; son kontrol limit sorunlarını yakalar.

---

## D-42: Retry zamanlama tablosu üzerinden çalışır

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Geçici bir hatada mesaj `retry_wait` durumuna alınır ve gönderim zamanı bekleme süresi kadar ileri alınır.
Dispatcher onu zamanı gelince tekrar kuyruğa koyar. Laravel'in kendi retry mekanizması kullanılmaz.

**Neden:** Zamanlama ve retry için tek bir mekanizma olur. Redis yeniden başlasa da bekleyen retry'lar kaybolmaz.
Deneme sayısı veritabanında kalır (D-18).

---

## D-43: Dispatcher satırları `FOR UPDATE SKIP LOCKED` ile alır

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Zamanı gelen mesajlar, başka bir sürecin kilitlediği satırları atlayan `FOR UPDATE SKIP LOCKED` sorgusuyla seçilir.

**Neden:** Birden fazla scheduler ya da worker aynı satırı aynı anda alamaz.

---

## D-44: Mock provider ayrı bir compose servisi

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Mock provider aynı kod tabanında ama ayrı bir süreç ve portta, kendi tablosuyla çalışır. Uygulamanın
diğer modüllerini kullanmaz. Uygulama ona HTTP üzerinden bağlanır.

**Neden:** Sağlayıcının gecikmesi ve timeout'ları API'yi yavaşlatmaz. Sistemler arasındaki sınır gerçekçi olur.
Gerçek bir sağlayıcıya geçmek için URL'yi değiştirmek yeter.

---

## D-45: Frontend bileşen kütüphanesi: Element Plus

**Durum:** Kabul edildi · 2026-11-28 · Güncellendi 2026-11-29 (PrimeVue yerine Element Plus)

**Karar:** Arayüz bileşenleri için Element Plus kullanılır; kütüphane bütün olarak içe aktarılır (otomatik içe aktarma
eklentisi yok) ve Türkçe dil paketiyle çalışır.

**Neden:** Adım adım sihirbaz, aramalı seçim kutuları, sayı girişleri, tarih-saat seçici, dialog ve tablo gibi bileşenler
hazır gelir; bir haftalık sürede arayüz bileşeni yazmakla vakit kaybedilmez. İlk tercih PrimeVue'ydu, ama PrimeVue 5
(Temmuz 2026'dan beri) lisans anahtarı isteyen ve anahtar yoksa uyarı gösteren ticari PrimeUI lisansıyla dağıtılıyor;
ücretsiz community lisansının uygunluk şartları ve yıllık yenilemesi var, `docker compose up` çalıştıran bir
değerlendiricinin bununla uğraşmaması gerekir. PrimeVue 4.5.5 hâlâ MIT ama Nisan 2026'dan beri yeni sürümü çıkmadı.
Element Plus MIT lisanslı, aktif olarak geliştiriliyor ve Türkçe dil paketiyle geliyor (D-55).

---

## D-46: `/metrics` Prometheus formatında

**Durum:** Kabul edildi · 2026-11-28

**Karar:** `/metrics` endpoint'i Prometheus metin formatında yanıt verir. Dashboard için ayrıca JSON veren bir
istatistik endpoint'i bulunur.

**Neden:** Standart bir format, Grafana gibi araçlara doğrudan bağlanabilir. Ekip Prometheus'u bu projede deneyimlemek istiyor.

---

## D-47: Tıklama takibi

**Durum:** Kabul edildi · 2026-11-28

**Karar:**
- Mesajlardaki linkler takip için kısa yönlendirme linklerine çevrilir. Her kısa kod tek bir mesaja ve linke
  karşılık gelir, linkte kişisel veri bulunmaz. Tıklama kaydedilir, kişi asıl hedefe yönlendirilir.
- Link olabildiğince kısa tutulur (kısa alan adı ve kısa kod).
- SMS'teki link 160 karakter hesabına dahildir.
- Dashboard'da kampanya, gönderim ve kanal bazında şunlar gösterilir: gönderilen, tıklayan kişi sayısı, tıklama
  oranı, hedefe ulaşan, dönüşüm oranı, ciro.

**Neden:** Pazarlamacı kampanyanın verimliliğini izleyebilmeli (D-24). SMS'te her karakter önemli olduğu için link kısa olmalı.

---

## D-48: Git akışı

**Durum:** Kabul edildi · 2026-11-28

**Karar:**
- Uzak depo açılırsa private olur.
- `main` en sona kalır. `develop` ana geliştirme dalıdır.
- Her modül `develop`'tan açılan ayrı bir dalda geliştirilir ve bitince `develop`'a birleştirilir.
- AI asistanı commit dahil hiçbir git işlemini onay almadan yapmaz.

**Neden:** Kullanıcı tercihi. Değişikliklerin kontrolü geliştiricide kalır.

---

## D-49: Seed başlangıçta 500 müşteri

**Durum:** Kabul edildi · 2026-11-28

**Karar:** İlk seed 500 müşteriyle başlar. Gerektiğinde (örneğin yük testi için) artırılır.

**Neden:** Geliştirme sırasında kurulum hızlı olur. Büyük veri şimdilik gereksiz.

**Not:** 2026-12-04 tarihinde 5.000 müşteriye çıkarıldı (D-91).

---

## D-50: Modül yapısı ve geliştirme sırası

**Durum:** Kabul edildi · 2026-11-28 (M1 düzeltmesiyle birlikte onaylandı)

**Karar:** Alan mantığı `app/Domain/<Modül>` altında bulunur, controller'lar ince kalır. Modüller:

| Modül | Sorumluluk |
|---|---|
| Catalog | Neyin sorgulanabileceği ve hangi değişkenlerin kullanılabileceği |
| Segment | Kuralı okuma, doğrulama, sorguya çevirme, kişi sayma |
| Llm | Sağlayıcıdan bağımsız LLM erişimi (Anthropic ve sahte istemci) |
| Generation | Brief'ten kural ve içerik üretme, doğrulama, düzelttirme, akış |
| Content | İçerik yapısı, doğrulama, kişiselleştirme, email HTML'i |
| Campaign | Kampanya aşamaları, onay, iptal |
| Scheduling | Kimin hangi mesajı ne zaman alacağı, zamanı gelenleri kuyruğa alma |
| Delivery | Gönderim, rate limit, hata sınıflandırma, retry, takılı mesaj kurtarma |
| MockProvider | Sahte SMS ve email sağlayıcısı (ayrı servis, D-44) |
| Monitoring | Sağlık, metrikler, dashboard verisi |
| Engagement (MVP sonrası) | Tıklama takibi, hedef kontrolü, simülatör |

Geliştirme sırası:
- **MVP:** M0 altyapı → M1 veri modeli ve seed → M2 Catalog ve Segment → M3 Llm ve segment üretimi → M4 kitle
  ekranları → M5 içerik üretimi → M6 içerik ve onay ekranları → M7 MockProvider → M8 onay, zamanlama ve gönderim →
  M9 izleme ve dashboard → M10 MVP kapanışı.
- **MVP sonrası:** P1 çoklu gönderim ve planlayıcı → P2 ürün kaynağı ve ürün bloğu → P3 hedef, atlama, bildirim,
  satın alma simülasyonu → P4 tıklama takibi ve verimlilik ekranı → P5 kullanım saatine göre gönderim → P6 "+N" görseli.

**Neden:** Modüller bağımlılık sırasına göre ilerler. Her modülün sonunda gösterilebilir bir çıktı olur.

---

## D-51: Ortak kurallar CONTRIBUTING.md'de

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Ekibin altın kuralları ve git akışı `CONTRIBUTING.md`'de tutulur. `CLAUDE.md` bu dosyayı içe aktarır ve
yalnızca AI asistanına özel çalışma talimatlarını ekler.

**Neden:** Kurallar tek bir yerde durur. İnsan geliştiriciler ve AI asistanı aynı kurallara uyar.

---

## D-52: Kod, veri modeli ve ekip kuralları İngilizce

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Kod (tanımlayıcılar, yorumlar, test adları), veri modeli (tablolar, kolonlar, enum değerleri), segment
kuralları ve katalog anahtarları, API alanları, commit mesajları, dal adları, `CONTRIBUTING.md` ve `CLAUDE.md` İngilizce yazılır.

**Neden:** Ekipte Türkiye dışından geliştiriciler olabilir.

---

## D-53: Commit mesajı formatı: Conventional Commits

**Durum:** Kabul edildi · 2026-11-28 (İngilizce kararıyla birlikte onaylandı)

**Karar:** Commit mesajları İngilizce ve `<type>(<scope>): <summary>` biçiminde yazılır. Örnek:
`feat(segment): add rule validator`. Ayrıntı `CONTRIBUTING.md`'de.

**Neden:** Hangi değişikliğin hangi modüle ait olduğu geçmişte tek bakışta görünür.

---

## D-54: README ve DECISIONS iki dilde

**Durum:** Kabul edildi · 2026-11-28

**Karar:** `README.md` ve `DECISIONS.md` İngilizce, `README.tr.md` ve `DECISIONS.tr.md` Türkçe tutulur. Her dosyanın
başında diğer dildeki versiyona link bulunur. İki versiyon aynı değişiklikte birlikte güncellenir.

**Neden:** Ekipte Türkiye dışından geliştiriciler olabilir; Türkçe versiyon da korunur. Case teslimi `README.md` ve
`DECISIONS.md` dosya adlarını bekliyor.

---

## D-55: Arayüz ve kampanya içeriği Türkçe; prompt'lar İngilizce

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Pazarlamacının kullandığı arayüz ve üretilen kampanya metinleri (SMS, email) Türkçedir. Claude'a giden
prompt'lar İngilizce yazılır ve çıktının Türkçe olması açıkça istenir.

**Neden:** Pazarlamacılar ve müşteriler Türk. Prompt'ları ise ekipteki herkes okuyup düzenleyebilmeli.

---

## D-56: Backend hata kodu ve parametre döndürür

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Kullanıcıya gösterilecek hatalarda backend metin yerine bir kod ve parametreler döndürür. Örnek:
`sms_too_long` ve `{affected_recipients: 8, limit: 160, longest: 167, shorten_by: 7}`. Arayüz bunu Türkçe cümleye
çevirir (D-07). Arayüz metinleri tek bir dosyada toplanır. Şimdilik çeviri kütüphanesi eklenmez.

**Neden:** Backend dilden bağımsız kalır, arayüz metinleri tek yerden yönetilir ve ihtiyaç oluşmadan genel amaçlı
altyapı kurulmaz (kural 3).

---

## D-57: Prometheus sunucusu M9'da compose'a eklenir; Grafana şimdilik yok

**Durum:** Kabul edildi · 2026-11-28

**Karar:** M9'da compose'a `/metrics` endpoint'ini okuyan ayrı bir Prometheus servisi eklenir. Grafana şimdilik eklenmez.

**Neden:** Ekip Prometheus'u öğrenmek istiyor; metrikleri sorgulamak için Prometheus'un kendi arayüzü yeterli. Gerekirse Grafana sonra eklenir.

---

## D-58: `.gitattributes` ile LF satır sonları

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Depoda `* text=auto eol=lf` satırını içeren bir `.gitattributes` dosyası bulunur. Metin dosyaları hem depoda
hem her çalışma kopyasında LF satır sonu kullanır.

**Neden:** Bazı makinelerde `core.autocrlf=true` ayarı var (Git for Windows'un varsayılanı); bu ayar dosyaları CRLF
ile açar. CRLF satır sonlu shell script'leri Linux container'larında çalışmaz.

---

## D-59: M0 sürümleri ve araçları

**Durum:** Kabul edildi · 2026-11-28

**Karar:**

| Bileşen | Sürüm |
|---|---|
| PHP | 8.5 |
| Laravel | 13 |
| PostgreSQL | 18 |
| Redis | 8.10 |
| Node (container içinde) | 26 (aktif LTS) |
| nginx | 1.30 (kararlı dal) |
| Laravel Horizon | 5.x |
| Frontend | create-vue ile oluşturulur: Vue 3.5, Vite 8, Vue Router 5, Pinia 4, Vitest 4.1, TypeScript 6.0. Element Plus 2.14 M4'te gelir (D-45) |

- Redis istemcisi: phpredis eklentisi.
- PHP eklentileri Dockerfile'da `install-php-extensions` ile kurulur.
- Kod stili: Pint (backend), ESLint ve Prettier (frontend).
- Backend testleri: PHPUnit.

**Neden:** PHP (8.6.0), PostgreSQL (19.0) ve Redis'in (8.12.0) en yeni sürümleri iki haftadan kısa süre önce çıktı; bir
önceki sürümler olgun ve hâlâ destekleniyor. phpredis Laravel'in varsayılan Redis istemcisi ve saf PHP olan predis'ten
daha hızlı. `install-php-extensions` eklentileri gerektirdikleri sistem paketleriyle birlikte tek satırda kurar; elle
kurulumdan daha kısa ve daha az kırılgan. Ortak kod stili ekibin kodunu tutarlı tutar. PHPUnit Laravel'in varsayılan test aracı.

**Not:** Vitest ve TypeScript sürümleri, create-vue'nun şablonun geri kalanıyla uyumlu diye seçtiği sürümlerdir (en
yeni 5.x değil Vitest 4.1; TypeScript 6.0). Bu, proje M0'da oluşturulurken netleşti.

---

## D-60: Laravel Sanctum ile kimlik doğrulama

**Durum:** Kabul edildi · 2026-11-28

**Karar:** Laravel Sanctum kurulur ve küçük bir giriş sistemi yapılır. Kimliği doğrulanmamış API istekleri reddedilir.

**Neden:** Sisteme yetkisiz erişim olmamalı.

**Not:** Ayrıntılar D-61'de.

---

## D-61: Kimlik doğrulama ayrıntıları

**Durum:** Kabul edildi · 2026-11-28

**Karar:**
- Sanctum SPA modunda kullanılır: oturum httpOnly bir cookie'de tutulur, API token'ı üretilmez.
- Kayıt ekranı yoktur. Seed, email ve parolası env'den gelen bir demo pazarlamacı hesabı oluşturur. Giriş denemeleri
  dakikada 5 ile sınırlanır.
- Giriş gerektirmeyen endpoint'ler: `/health`, `/health/ready`, `POST /api/login`, `/sanctum/csrf-cookie` ve tıklama
  linkleri `/r/{kod}` (P4). `/metrics` kullanıcı girişi istemez ama Prometheus'un gönderdiği sabit bir token ile korunur.
  Horizon paneli yalnızca giriş yapmış kullanıcıya açıktır.
- Backend girişsiz kullanıcıyı hiçbir yere yönlendirmez: giriş ekranı frontend'dedir; oturumu olmayan istek, email
  önizlemesi gibi doğrudan açılan bir sayfa da olsa `unauthenticated` (401) alır. Oturum cookie'si yalnızca frontend'in
  adresinden gelen isteklerde geçerlidir (Sanctum'un stateful domain'leri).
- Veri modeli: Laravel'in hazır `users` ve `sessions` tabloları kullanılır; `campaigns` tablosuna `created_by` ve `approved_by` eklenir.
- Yerleşim: backend tarafı (Sanctum, `login`, `logout` ve `me` endpoint'leri, demo kullanıcı, testler) M0'da yapılır;
  giriş ekranı M4'te gelir.

**Neden:** Vite proxy'si sayesinde tarayıcı frontend'i ve API'yi aynı adreste görür; Sanctum'un SPA modu tam olarak bu
durum için tasarlanmıştır. JavaScript'in okuyamadığı bir cookie, localStorage'daki bir token'ın aksine XSS ile
çalınamaz; SSE isteği de aynı cookie ile doğrulanır. Sağlık kontrolleri ve tıklama linkleri giriş olmadan çalışmalıdır.
Backend tarafının M0'da yapılması, M2'den itibaren yazılan her endpoint'in baştan korumalı olmasını sağlar.

---

## D-62: Kullanıcıya gösterilen API hatalarının gövdesi

**Durum:** Kabul edildi · 2026-11-29

**Karar:** Kullanıcıya gösterilen API hatalarının gövdesi `{"error": {"code": "...", "params": {...}}}` biçimindedir.
`code` sabit, snake_case bir tanımlayıcıdır; `params` arayüzün mesajı oluşturmak için ihtiyaç duyduğu değerleri taşır,
değer yoksa boş bir nesnedir. M0'da `invalid_credentials` (422), `unauthenticated` (401) ve `too_many_attempts`
(429, `retry_after` ile) için kullanılıyor. Gövde tek bir yerde, `App\Http\ApiError` sınıfında oluşturulur. Alan
doğrulama hataları şimdilik Laravel'in varsayılan biçiminde kalır.

**Neden:** D-56'yı somutlaştırır: her hata aynı biçimdedir ve arayüz her kodu Türkçe metne çevirebilir.

---

## D-63: Veri modeli ve her tabloyu hangi modülün oluşturduğu

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- Veri modelinin tamamı baştan tasarlanır (D-36), ama her tablonun migration'ı o tabloyu ilk kullanan modülde eklenir.
- M1, segment motorunun sorgulayacağı müşteri verisini oluşturur:
  - `customers`: ad ve soyad, unique email, unique telefon, şehir, doğum tarihi, üyelik tarihi, `sms_opt_in`, `email_opt_in`
  - `products`
  - `customer_events`: ürün ve zaman bilgisiyle davranış olayları; `source` değeri `seed` ya da `simulator` (D-33)
  - `customer_activity_profiles`: her müşteri için bir kalıp ve 24 saatlik ağırlık (D-25)
- Sonraki modüller şunları ekler: `campaigns` ve `llm_calls` (M3), `campaign_waves` ve `campaign_contents` (M5),
  `campaign_recipients` ve `deliveries` (M8).
- `campaigns` ve `deliveries` UUID kullanır: mesaj kimliği provider'ın idempotency key'idir (D-18) ve kampanya
  adreslerinde sıralı numaralar görünmez.
- İzinler geçmişi tutulmadan açık/kapalı olarak saklanır; gönderimden hemen önceki kontrol için bu yeterlidir (kural 5).
- Zamanlar UTC olarak saklanır; müşterinin yerel saati Türkiye saatidir (D-25).

**Neden:** Modelin baştan tasarlanması sonraki özelliklerin büyük değişiklik gerektirmemesini sağlar; tabloların
yalnızca kullanıldıklarında oluşturulması kullanılmayan altyapıyı önler (kural 3).

**Not:** Satın almalar sipariş tablolarıyla modellenir (D-65); ürün görselleri D-66'da.

---

## D-64: Seed verisi

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- Sabit bir rastgelelik tohumu her makinede aynı veriyi üretir.
- Türkçe isimler (Faker `tr_TR`); yaklaşık %5'i bilerek uzun (çift isim, uzun soyadlar).
- Email adresleri ayrılmış `@example.com` alan adını kullanır. Telefonlar rastgele `+90 5xx` numaralarıdır ve yalnızca
  mock provider'a gider.
- Şehirler: İstanbul yaklaşık %35, ardından Ankara, İzmir, Bursa, Antalya ve diğerleri.
- İzinler: SMS yaklaşık %65, email yaklaşık %75.
- Birkaç kategoride ürünler (yaklaşık 60; D-91 ile 184).
- Son 120 günün davranışları: ürün görüntülemeleri kısmen sepete eklemeye, onlar da kısmen satın almaya dönüşür;
  örnek brief'in kitlesi boş çıkmayacak şekilde ayarlanır.
- Kullanım profilleri: 4 kalıp (sabahçı, öğlenci, akşamcı, gece kuşu) ve biraz rastgelelik; müşterilerin yaklaşık %5'inin profili yoktur.
- Müşteri sayısını `SEED_CUSTOMERS` belirler; varsayılan 500 (D-49), D-91 ile 5.000.
- `app:seed-if-empty` kullanıcılar yerine müşterilere bakar; böylece mevcut veritabanları silinmeden müşteri verisini alır.
  Seed tek bir transaction içinde çalışır: yarıda kesilen bir seed geride hiçbir şey bırakmaz; bir sonraki başlangıç,
  müşterisi olup davranışı olmayan bir veritabanını atlamak yerine yeniden seed eder.

**Neden:** Tekrarlanabilir demo ve testler; kişiselleştirme sonrası limit kontrolü için gerçek vakalar (D-07); ayrılmış
email alan adı gerçek bir posta kutusuna asla yazılmamasını garanti eder (D-02); profili olmayan müşteriler planlayıcının
yedek davranışını test eder.

---

## D-65: Satın almalar sipariş olarak saklanır

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- `orders`: müşteri, toplam tutar, siparişin verildiği zaman, `source` (`seed` ya da `simulator`).
- `order_items`: sipariş, ürün, adet, birim fiyat, satır tutarı.
- Satın almalar ayrıca olay olarak saklanmaz: `customer_events` yalnızca ürün görüntüleme ve sepete ekleme olaylarını tutar.
- Katalog her davranışın hangi tablodan okunacağını bilir; satın alma koşulları sipariş tablolarını sorgular. Kural yapısı (D-29) değişmez.
- İade ve iptal şimdilik modellenmez; her sipariş verilmiş sayılır.

**Neden:** Yalnızca satın alma olaylarıyla üç ürünlü bir sipariş üç sipariş sayılırdı ve ortalama sepet tutarı
hesaplanamazdı. Pazarlamacılar sipariş üzerinden düşünür ve gerçek e-ticaret verisi de böyledir. Satın almaların tek
bir yerde tutulması aynı bilginin iki kez saklanmasını önler (kural 4).

---

## D-66: Ürün görselleri harici bir CDN'den gelir

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- `products.image_url`, harici bir CDN'deki webp görselin tam adresini tutar; görseller bir S3 bucket'ta duruyormuş gibi
  kurgulanır. Uygulama bu adresleri yalnızca okur; görsel saklamaz ve sunmaz.
- Kaynak: test ve prototip için yayımlanmış sahte ürün verisi olan DummyJSON (CDN'inde webp görseller). Seçilen ürünlere
  Türkçe adlar ve TL fiyatları verilir, çünkü ürün adları Türkçe SMS ve email metinlerinde görünür (D-55). Liste depoda
  bir fixture dosyası olarak durur.
- Şimdilik seçilmeyen yol: compose içinde S3 uyumlu bir depolama servisi ve görsellerin açılışta yüklenmesi. İnternetsiz
  çalışırdı ama bir servis, AWS SDK ve bir yükleme adımı ekler ve görselleri yeniden dağıtmış olurduk.

**Neden:** İstendiği gibi görseller kendi sistemimizin dışında kalır ve MVP'ye ek altyapı eklenmez. Uygulama yalnızca
`image_url` okuduğu için ileride gerçek bir bucket'a geçmek sadece adresleri değiştirmek demektir.

**Etkisi:** İnternet olmadan görseller görünmez; akışın geri kalanı çalışmaya devam eder.

---

## D-67: Segment kuralının biçimi

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- Kural, kökü her zaman bir grup olan bir ağaçtır: `{"type": "group", "match": "all" | "any" | "none", "children": [...]}`.
  `none`, çocuklardan hiçbirinin uymadığı anlamına gelir; "değil" ayrı bir düğüm türü değil, grubun bir değeridir.
- `attribute`: `{"field", "op", "value"}`, örneğin `{"field": "city", "op": "in", "value": ["İstanbul"]}`.
- `event`: `{"event", "within_days", "filters"?, "aggregate", "op", "value"}`. "Hiç yapmamış" koşulu `count` `eq 0` olarak yazılır.
- `sequence`: `{"first": {"event", "within_days", "filters"?}, "not_followed_by": {"event", "same_product", "within_days"?}}`.
- Sınırlar (D-29): en fazla 3 seviye grup, en fazla 20 koşul, 1–365 günlük zaman penceresi.

**Neden:** Tek bir yapı çok farklı brief'leri ifade eder (D-04). "Değil"in grubun bir değeri olması ağacı küçük tutar;
Claude, editör ve derleyici bir düğüm türünü daha az ele alır.

---

## D-68: Alan kataloğu

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- Müşteri alanları:
  - `city`: 81 ilden biri; büyük-küçük harf ve Türkçe karakterden bağımsız eşleşir ("istanbul", "İstanbul" olur). Operatörler `in`, `not_in`.
  - `gender`: `female` veya `male` (D-91 ile eklendi). Operatörler `in`, `not_in`.
  - `age` (doğum tarihinden) ve `days_since_signup` (üyelik tarihinden). Operatörler `eq`, `gt`, `gte`, `lt`, `lte`, `between`.
- Olaylar: `product_view` ve `cart_add` `customer_events` tablosundan; `purchase` `orders` ve `order_items` tablolarından okunur (D-65).
  Filtreler: kategoriler ve ürün kimlikleri.
- Toplama türleri: `count` olay sayısıdır, `purchase` için filtreye uyan bir kalem içeren sipariş sayısıdır;
  `total_amount` (yalnızca satın alma) filtreye uyan sipariş kalemlerinin toplamıdır.
- Sıralamalar: `first` `product_view` ya da `cart_add`; `not_followed_by` `cart_add` ya da `purchase` olabilir.
- Katalog API'si yalnızca anahtar döndürür; Türkçe etiketleri frontend ekler (D-56).

**Neden:** Doğrulayıcı, editör ve prompt için neyin sorgulanabileceğinin tek ortak tanımı olur (kural 4).

---

## D-69: `opis/json-schema` ile JSON Schema doğrulaması

**Durum:** Kabul edildi · 2026-11-29

**Karar:** Segment kuralının yapı kontrolü `opis/json-schema` ile `backend/resources/schemas/segment-rule.schema.json`
dosyasına göre yapılır. Şema yalnızca yapıyı tarif eder; alanın, olayın ya da değerin gerçekten var olup olmadığı katalogla kontrol edilir.

**Neden:** D-39, Claude'a verilen şemayla backend doğrulamasının aynı dosya olmasını istiyor; bunun için PHP'de bir JSON
Schema doğrulayıcısı gerekir. `opis/json-schema` draft 2020-12'yi ve kural ağacının ihtiyaç duyduğu kendine referans
veren şemaları destekler. `justinrainbow/json-schema` eski sürümleri hedefler; Laravel'in validator'ı JSON Schema okumaz,
şemayı iki kez yazmak gerekirdi.

---

## D-70: Segment API'si

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- `GET /api/catalog`: kural editörü için alanlar, operatörler, olaylar, filtreler, sınırlar, şehirler ve kategoriler.
- `POST /api/segments/preview` ve `{rule}`: geçerli bir kural için 200 ile kitle büyüklüğü (`total`, `sms`, `email`) ve
  normalize edilmiş kural; geçersiz bir kural için D-62 biçiminde `invalid_segment_rule` ile 422. `params.errors` her
  sorunu `{path, code, params}` olarak listeler, örneğin `{"path": "children[1].field", "code": "unknown_field", "params": {"field": "gender"}}`.
- İki endpoint de giriş yapmış kullanıcı ister.

**Neden:** Editörün kontrollerini oluşturmak için kataloğa, kural değişirken de canlı sayıma ihtiyacı var (D-29). Yolu
olan hata kodları, arayüzün kuralın tam olarak hangi kısmının hatalı olduğunu göstermesini sağlar.

---

## D-71: Claude JSON'u structured outputs ile döndürür; kural şeması derinlik sınırına göre açılır

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- Claude yanıtını structured outputs ile (`output_config.format` ve bir JSON Schema) döndürür; bu, yanıtın şemaya
  uymasını garanti eder. Zorunlu tool çağrısı kullanılmaz: güncel modeller onu 400 ile reddeder.
- Structured outputs kendine referans veren şemaları, `if/then`'i, `minItems`'ı ve sayı sınırlarını desteklemez. Bu
  yüzden kural şeması 3 seviye sınırına (D-29) göre açılır: 1. seviye grup koşul ya da 2. seviye grup, 2. seviye grup
  koşul ya da 3. seviye grup, 3. seviye grup yalnızca koşul içerir. Koşulun türü `anyOf` ile seçilir.
- Boş gruplar ve sayı sınırları backend'in anlam kontrolünde denetlenir (boş grup için `empty_group`).
- Şema hataları yalnızca düğümün `type` değeriyle eşleşen `anyOf` seçeneği için raporlanır; böylece net kalırlar.

**Neden:** Yapıyı API garanti eder, Claude ve backend tek dosyayı kullanmaya devam eder (D-39) ve derinlik sınırı artık
şemanın kendisindedir. İki şema tutmak D-39'u bozardı; zorunlu olmayan bir tool ise yapı garantisini kaybettirirdi.

---

## D-72: Resmi Anthropic PHP SDK'sı

**Durum:** Kabul edildi · 2026-11-29

**Karar:** Anthropic adapter'ı Claude'u resmi PHP SDK'sı (`anthropic-ai/sdk`) ile çağırır. SDK'yı yalnızca adapter
kullanır; `LlmClient` arayüzünün üstündeki her şey SDK'dan bağımsızdır.

**Neden:** SDK bakımı yapılan, tipli bir kütüphanedir; retry'ları, streaming'i ve hata tiplerini kendisi yönetir. HTTP
çağrılarını Laravel'in client'ıyla yazmak bunları yeniden yazmak olurdu. Sahte LLM SDK'nın altında devreye girdiği için
testler SDK'ya dokunmaz (D-38).

---

## D-73: Model ve istek ayarları

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- Model: `claude-sonnet-5-5`, `ANTHROPIC_MODEL` ile değiştirilebilir.
- Effort `ANTHROPIC_EFFORT` ile açıkça ayarlanır (varsayılan `medium`). Thinking modelin varsayılanında (adaptive) kalır;
  Sonnet 5.5 kapatılmasını reddeder.
- Reddedilen bir istek (`stop_reason: refusal`) arayüze `llm_refused` olarak bildirilir. Reddedilen isteği başka bir
  modele gönderen sunucu taraflı yedek (`fallbacks: "default"`) açıktır.

**Neden:** Bu, yerelde çalışan bir teknik case; Sonnet 5.5, Opus 5.5'in yarı fiyatına (milyon girdi / çıktı tokenı
başına 4$ / 20$ yerine 2$ / 10$). Model seçimi proje sahibinin kararıdır.

---

## D-74: Segment üretimi ve kampanya API'si

**Durum:** Kabul edildi · 2026-11-29 · Güncellendi 2026-11-29 (cevap link hedefini de önerir, D-79) · Güncellendi 2026-12-03 (üretime değişmiş bir brief gönderilebilir; elle düzenleme varsayımları temizler, D-87)

**Karar:**
- Claude'un segment çıktısı `{rule, assumptions, link}`'tir. `assumptions`, Claude'un brief'i yorumlarken yaptığı
  varsayımlardır; Türkçe yazılır ve pazarlamacıya gösterilir. `link` önerilen link hedefidir (D-79). Çağrı stream
  edilmez; doğrulama geçmezse Claude bir kez düzeltmeyi dener (D-40). Her çağrı `llm_calls` tablosuna yazılır.
- `campaigns` (D-63): UUID, ad, brief, kanallar, durum (`draft` → `audience_ready`), segment kuralı ve kaynağı (`llm` ya
  da `manual`), varsayımlar, kuralı hangi LLM driver'ının ürettiği, `created_by`, `approved_by`, `approved_at`, `cancelled_at`.
- `llm_calls`: amaç, driver, model, istek, ham yanıt, geçerlilik, hatalar, deneme numarası, durma nedeni, süre, token sayıları.
- Endpoint'ler: `POST /api/campaigns` (brief ve kanallar), `GET /api/campaigns/{id}`,
  `POST /api/campaigns/{id}/segment/generate`, `PUT /api/campaigns/{id}/segment` (elle düzenlenmiş kural; aynı doğrulama).
  Hatalar: `segment_generation_failed` (422) ve `llm_unavailable` (503).
- Prompt'lar İngilizcedir ve Türkçe çıktı ister (D-55); segment prompt'u kataloğu anlatır (D-68).

**Neden:** Pazarlamacıya brief'in nasıl okunduğunu gösterir, kuralı düzenlenebilir tutar, maliyeti ve hataları ölçülebilir kılar.

---

## D-75: Sahte LLM

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- `LLM_DRIVER`, `fake` (varsayılan) ya da `anthropic` seçer.
- Testlerde sahte LLM, her testin sıraya koyduğu yanıtları döndürür; böylece önce hatalı sonra düzeltilmiş çıktı,
  reddetme ve zaman aşımı denenebilir.
- Key olmayan geliştirme ortamında sahte LLM brief'ten (şehir adları, "sepet", "son N gün") makul bir kural üretir.
  Ürettiği sonuçlar işaretlenir; arayüz bunu belirtebilir.

**Neden:** Bütün akış API key olmadan çalışır ve test edilebilir (D-03); gerçek adapter tek bir ayarla açılır.

---

## D-76: Kampanya listesi endpoint'i

**Durum:** Kabul edildi · 2026-11-29

**Karar:** `GET /api/campaigns`, kampanyaları en yeniden eskiye, sayfa başına 20 kayıt olarak, Laravel'in sayfalama
alanlarıyla döndürür. Liste öğelerinde kitle sayıları yoktur; böylece liste her satır için ayrı bir kitle sorgusu çalıştırmaz.

**Neden:** Kampanya listesi ekranı (M4) buna ihtiyaç duyar; kitle sayıları kampanya sayfasına aittir.

---

## D-77: Frontend'in HTTP katmanı küçük bir `fetch` sarmalayıcısıdır

**Durum:** Kabul edildi · 2026-11-29

**Karar:** Bütün API çağrıları tarayıcının `fetch`'i etrafındaki tek bir küçük sarmalayıcıdan geçer. Sarmalayıcı JSON
gönderir, Sanctum CSRF başlığını ekler (`XSRF-TOKEN` cookie'sinden `X-XSRF-TOKEN`; cookie yoksa `/sanctum/csrf-cookie`'den
alınır), 419'dan sonra bir kez tekrar dener, hata yanıtlarını tek bir tipli hataya çevirir (D-62 kodları ve Laravel'in
alan doğrulama hataları) ve 401'i bildirir; böylece uygulama kullanıcıyı giriş ekranına gönderebilir. axios kullanılmaz.

**Neden:** M5, üretilen metni SSE ile akıtıyor ve bu akış zaten `fetch`'in yanıt gövdesinden okunuyor; normal istekler ve
akışlar için iki yerine tek mekanizma olur ve ek bağımlılık gerekmez. axios'un buradaki tek gerçek avantajı CSRF
başlığını otomatik eklemesi olurdu; bu da burada birkaç satır.

---

## D-78: Ekranlar responsive ve telefonda da kolay kullanılır

**Durum:** Kabul edildi · 2026-11-29

**Karar:** Yapılan ya da değiştirilen her ekranın mobil görünümü aynı değişiklikte responsive yapılır (`CONTRIBUTING.md`
altın kural 7). Ekran 360 px genişlikte ve masaüstü ekranda kontrol edilir: sayfa yatay kaydırılmaz, metin ya da
kontrol kesilmez, kontroller dokunmaya yetecek büyüklüktedir ve ana işlem kolayca bulunur. Ekranın nasıl uyum
sağlayacağı ekran ekran seçilir; örneğin bir tablo dar ekranda kart listesine dönüşebilir.

**Neden:** Amaç en yüksek kullanılabilirlik: pazarlamacı istediği işi, telefondan da, uğraşmadan yapabilmeli. 360 px
yaygın en dar telefonların genişliği; orada çalışan bir ekran diğerlerinde de çalışır.

---

## D-79: Kampanya linkleri bir link hedefinden otomatik kurulur

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- İçerikte yalnızca `{{link}}` yer tutucusu bulunur; backend onu her alıcı için doldurur. Pazarlamacı alıcı başına link
  yazmaz.
- Kampanyanın bir link hedefi vardır. Claude onu segment kuralıyla birlikte önerir (D-74); pazarlamacı değiştirebilir.

  | Tür | Link |
  |---|---|
  | `product` | Alıcının ilgilendiği ürün: `{SHOP_URL}/productDetails?productId={id}`. Böyle bir ürün yoksa mağazanın ana sayfası |
  | `cart` | `{SHOP_URL}/cart` |
  | `category` | `{SHOP_URL}/category?slug={kategori}`; kategori katalogda olmalıdır |
  | `home` | `{SHOP_URL}` |
  | `custom` | Pazarlamacının kampanya başına bir kez girdiği adres. Mağazanın adresinde, onun bir alt alan adında ya da `CAMPAIGN_LINK_HOSTS` içindeki bir adreste olmalıdır (değilse `link_not_allowed`). Yalnızca pazarlamacı seçebilir |

- `product` linkinin ürünü: alıcının sepete eklediği ve sonrasında satın almadığı en son ürün; yoksa görüntülediği ve
  sonrasında satın almadığı en son ürün. Kuralın davranış koşullarındaki en geniş zaman aralığı kadar geriye bakılır
  (yoksa 30 gün). Kural kategori ya da ürün filtreliyorsa yalnızca onlar sayılır; bunu segmentin kendi filtre kodu
  belirler: ürün bir koşulun bütün filtrelerine uymalıdır ve her koşul ayrı sayılır. `none` grubunun altındaki koşullar
  atlanır, çünkü kitlenin sahip olmadığı davranışı anlatırlar.
- Linkleri tek bir sınıf kurar; önizleme, onay kontrolü ve gönderim aynı linki alır (D-31). Seçilen ürün onayda
  sabitlenir (D-41, M8).
- Hedefi değiştirmek metinlerin yeniden yazılmasını gerektirmez, çünkü metinlerde yer tutucu vardır; içerik her
  kontrol edildiğinde sınırlar yeni linklerle yeniden kontrol edilir.
- `PUT /api/campaigns/{id}/link` hedefi değiştirir. Mağazanın adresi ve sayfa yolları `config/shop.php` ve `SHOP_URL` ile ayarlanır.
- Sonrası: email'in ürün bloğu (P2) aynı seçimi kullanır; tıklama takibi (P4) linkleri bir yönlendirme adresinden geçirecek.

**Neden:** Her alıcı için link yazmak uygulanabilir değil. Kampanyanın götüreceği sayfa kampanyaya bağlıdır, bu yüzden
alıcının değil kampanyanın bir ayarıdır. Claude brief'ten hangi tür sayfanın uyduğunu çıkarabilir ama hiçbir zaman URL
yazmaz (D-32).

---

## D-80: İçerik, kişiselleştirme ve kontroller

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- **Alanlar:** SMS içeriği `{text}`'tir. Email içeriği `{subject, preheader, headline, paragraphs (1–3), button_text}`'tir.
  JSON Schema'ları (`resources/schemas/*-content.schema.json`) hem Claude'a verilen structured output şeması hem de
  backend'in yapı kontrolüdür (D-39).
- **Yer tutucular:** `{{first_name}}`, `{{last_name}}`, `{{city}}` ve yalnızca SMS'te `{{link}}`; email'de linki düğme
  açar. Her yer tutucunun her zaman bir değeri vardır. Çift süslü parantez içindeki başka her metin `unknown_variable` olur.
- **Metin kuralları:**
  - HTML yok (`html_not_allowed`).
  - URL ya da `www.` adresi yok (`url_not_allowed`).
  - Yer tutucuya ek getirilmez (`suffix_after_placeholder`): Türkçede ek kelimeye göre değişir; `{{city}}'deki`
    İzmir için doğru, Ankara için yanlıştır. Prompt Claude'dan her yer tutucuyu tek başına bırakmasını ister; onay da
    bu kontrolleri yeniden çalıştırır, böylece kuraldan önce kaydedilmiş içerik gönderilemez. (Canlı API
    denemesinden sonra 2026-12-02'de eklendi.)
  - Boş alan yok.
  - En fazla 3 paragraf.
  - Email düzenini okunur tutan şablon üst sınırları (`field_too_long`): preheader 120, başlık 80, paragraf 600 ve düğme
    metni 30 karakter.
  - Baştaki ve sondaki boşluklar kırpılır; metnin başka hiçbir yeri değiştirilmez (kural 5).
- **Kişiselleştirme sonrası sınırlar (D-07):**
  - SMS metni (160) ve email konusu (80) her alıcı için doldurulup ölçülür. Alıcı, segment kuralına uyan ve o kanala
    izin vermiş müşteridir.
  - Fazla uzun bir metin `text_too_long` hatası verir. Parametreleri sınır, alıcı sayısı, en uzun uzunluk ve kısaltma
    miktarıdır; arayüz bunları D-07'deki cümleyle gösterir.
  - Karakterler Unicode karakter olarak sayılır: "İ" de "a" da tek karakterdir. Bu bir SMS segment sayımı değildir.
- **Önizleme örneği:** en uzun isimli alıcı (D-31) ya da pazarlamacının kitleden seçtiği bir alıcı.
- **Üretim (D-30, D-40):**
  - Her kanal kendi çağrısıyla üretilir.
  - Prompt'ta brief, kampanya adı, segment varsayımları, alıcı sayısı, kitledeki her yer tutucunun en uzun değeri ve
    linkin neyi açtığı bulunur. Bu sayede Claude sınırları ilk denemede tutturabilir.
  - Doğrulamadan ya da sınır kontrolünden geçmeyen cevap, sorunlarıyla birlikte bir kez Claude'a geri gönderilir.
  - Her çağrı `llm_calls` tablosuna yazılır (`content_sms`, `content_email`).
- **Düzenleme:** elle düzenlenen içerik aynı doğrulama ve sınır kontrolünden geçer ve yalnızca geçerse kaydedilir.
  Önizleme ucu kaydedilmemiş alanları kontrol eder.
- **Tablolar (D-63):**
  - `campaign_waves`: gönderim başına bir satır; MVP'de bir tane.
  - `campaign_contents`: gönderim ve kanal başına bir satır. Yer tutuculu alanları, kaynağı (`llm`/`manual`), LLM
    driver'ını ve şablon sürümünü (`sms-v1`, `email-v1`, D-41) tutar.
  - Kişiselleştirilmiş metin saklanmaz.
- **Durum:** seçilen her kanalın içeriği olunca kampanya `content_ready` olur. Eksik kanal varsa `audience_ready`'ye,
  kural yoksa `draft`'a döner.
- **Email HTML'i (D-32):** email, tablo ve satır içi stil kullanan bir Blade şablonundan kurulur. Kişiselleştirilmiş her
  metin HTML olarak kaçışlanır. Mağaza adı `SHOP_NAME`'den gelir.
- **Endpoint'ler:**
  - `PUT /api/campaigns/{id}/contents/{channel}`: düzenlenmiş içeriği kaydeder.
  - `POST /api/campaigns/{id}/contents/{channel}/preview`: kaydedilmemiş alanlar; isteğe bağlı `customer_id` örnek
    alıcıyı seçer. Örnek alıcının mesajını, sorunları ve sınırlı her alan için sınırı ve kişiselleştirme sonrası en
    uzun uzunluğu döndürür. En uzun uzunluk sınıra uyulduğunda da döner; düzenleyici böylece "en uzun 148 / 160"
    gösterebilir.
  - `GET /api/campaigns/{id}/contents/email/preview`: kayıtlı email'in HTML'i.
  - Katalog, kanal başına yer tutucuları ve link türlerini listeler.

**Neden:**
- D-07'nin ve kural 5'in sınır sözünü tutmanın tek yolu her alıcıyı kontrol etmektir.
- Claude'a en uzun değerleri vermek, sınır sorunlarının çoğunu düzeltme turuna kalmadan ilk denemede çözer.
- Karakterleri insanların okuduğu gibi saymak, case'teki 160 ve 80 sınırlarıyla örtüşür. GSM segment sayımı başka bir
  şeyi ölçerdi (Türkçe harfler UCS-2'ye ve 70 karakterlik segmentlere geçirir).

---

## D-81: İçerik kanal başına Server-Sent Events ile akarak gelir

**Durum:** Kabul edildi · 2026-11-29

**Karar:**
- **Uç nokta:** `POST /api/campaigns/{id}/contents/{channel}/generate`, `text/event-stream` ile yanıt verir. Kanal başına
  bir akış vardır; iki kanal aynı anda üretilebilir ve biri tek başına yeniden üretilebilir (D-30).
- **Olaylar:**
  - `attempt` `{attempt}`: bir deneme başladığında.
  - `delta` `{text}`: Claude'un JSON cevabının her parçası için.
  - `done` `{campaign}`: içerik doğrulanıp kaydedildikten sonra.
  - `error` `{code, params}`: örneğin `llm_unavailable`, `llm_refused` ya da sorunlarıyla birlikte `content_generation_failed`.
  - Akış başlamadan bulunan sorunlar normal JSON hatalarıdır: `audience_not_ready` (409), `channel_not_selected` (422).
- **Backend'in gönderdiği:** Claude'un ham metni, parça parça. Ekran, eksik JSON'u okuyarak alanları yazıldıkça
  gösterir (M6). Geçerli sonuç, doğrulanmış `done` olayıdır.
- **Akışın yol boyunca korunması:**
  - Resmi SDK'nın akışlı çağrısı (`createStream`), akış modundaki bir Guzzle istemcisiyle çalışır. Varsayılan HTTP
    istemcisi cevabın tamamını beklerdi.
  - Laravel'in event stream'i `X-Accel-Buffering: no` gönderir, bu yüzden nginx tamponlamaz.
  - Vite proxy'si üzerinden doğrulandı: parçalar tek tek geliyor.
- **Sahte LLM**, geliştirmede cevabını kısa aralıklarla küçük parçalar halinde akıtır (`LLM_FAKE_STREAM_DELAY_MS`,
  testlerde 0).
- `LlmClient`'a `stream()` eklenir: metni parça parça verir ve tam cevabı döndürür. Böylece sahte LLM yine en alt
  katmanda devreye girer (D-38).
- **Ekranda (2026-12-04'te eklendi, aynı gün değişti):** Claude bir kanalı yazarken ekran düzenleyicinin yerleşimini
  korur, böylece hiçbir şey zıplamaz. Metin düzenleyicinin kendi alanlarına salt okunur olarak akar; boş alanlar hafifçe
  parlar, önizleme tarafı önce Claude'un yazdığını, sonra metnin kontrol edildiğini söyler. Link satırı ve adım çubuğu
  yerinde kalır ama kullanılamaz. İlk kontrol gelince alanlar düzenlenebilir olur ve önizleme yumuşakça belirir.

**Neden:**
- D-13 SSE ister.
- İstek `fetch` ile okunan bir `POST`'tur (D-77), bu yüzden her değişiklik gibi CSRF başlığını taşır.
- Ham parçaları göndermek backend'i sade tutar. PHP'de eksik JSON'u alan alan olaylara çevirmek, ek bir fayda olmadan
  akan JSON ayrıştırıcısı gerektirirdi.

---

## D-82: İçerik ve kontrol ekranları

**Durum:** Kabul edildi · 2026-11-29 · Güncellendi 2026-11-30 (4. adımda onay ve gönderim, D-84)

**Karar:**
- **Onaydan önce 4. adım** bir özet, son kontrol ve onay ekranıdır:
  - Özette kampanya, seçilen kanalların kitle sayıları, link hedefi ve kural görünür.
  - Her kanalın kayıtlı içeriği bütün alıcılara göre kontrol edilir ve örnek alıcı için gösterilir.
  - "Onay ve gönderim" kartı gönderim ayarlarını içerir: hemen ya da Türkiye saatiyle bir tarih ve saatte, ve
    backend'in varsayılanlarıyla doldurulmuş sessiz saatler. Altındaki plan, gönderimin ne zaman başlayacağını ve
    sessiz saatlerin onu kaydırıp kaydırmadığını gösterir.
  - "Onayla ve zamanla" önce onay ister. Yalnızca her kanalın kontrolü geçtiğinde aktiftir. Onay engellenirse her
    sorun kanalı ve alanıyla listelenir; içerik adımına dönen bir düğme de gösterilir.
- **Onaydan sonra 4. adım** gönderim kartını gösterir:
  - İlerleme, kanal ve duruma göre mesaj sayıları, başlangıç ve son gönderim zamanı ve gönderim sınırı.
  - Kampanya tamamlanana ya da iptal edilene kadar her saniye sorgulanır (D-14).
  - "Gönderimi iptal et" önce onay ister.
  - Kitle ve içerik adımları bir uyarıyla salt okunur açılır. Düzenleme, kaydetme ya da üretme düğmeleri yoktur; bu
    yüzden açılmaları hiçbir zaman üretim başlatmaz.
- **İçeriğin ne zaman üretildiği:**
  - Kitle adımındaki "İçeriğe geç", seçilen bir kanalın içeriği yoksa içerik adımını `generate=1` ile açar. Sayfa bu
    işareti siler ve eksik bütün kanalları paralel üretir.
  - İçerik adımını başka bir yoldan açmak hiçbir zaman LLM çağrısı başlatmaz. İçeriği olmayan kanal "İçerik üret" sunar.
  - "Yeniden üret", içerik elle düzenlendiyse ya da kaydedilmemiş değişiklik varsa önce sorar.
- **Üretim sırasında:** metin Claude yazdıkça görünür; eksik JSON okunarak gösterilir (D-81). SMS bir telefon
  balonunda, email alanlarıyla görünür. İkinci deneme, Claude'un metni düzelttiğini gösterir. Doğrulanmış sonuç
  onun yerine geçer.
- **Üretim başarısız olunca (D-40):** Claude'un son cevabı kaydedilmemiş değişiklik olarak düzenleyiciye yüklenir.
  Sorunlar ait oldukları alanın yanında işaretlenir; pazarlamacı düzeltip kaydeder.
- **Düzenleme:**
  - Her değişiklikten 400 ms sonra backend alanları bütün alıcılara göre kontrol eder. Düzenleyici örnek alıcıyı (en
    uzun isim, D-31), onun mesajını, şablon uzunluğunu ve kişiselleştirme sonrası en uzun uzunluğu sınırıyla birlikte
    gösterir. Sorunlar ait oldukları alanın yanında görünür.
  - Yer tutucular düğmelerle imlecin olduğu yere eklenir; pazarlamacı `{{first_name}}` yazmak zorunda kalmaz.
  - Email, backend'in HTML'iyle sandbox'lı bir iframe'de önizlenir (D-32); telefonda form ve önizleme iki sekmedir.
  - Kaydetme kanal başınadır ve yalnızca değişiklik varsa ve son kontrol geçtiyse yapılabilir. Kaydedilmemiş
    değişiklikle sayfadan çıkmak önce sorar.
- **Link hedefi:** içerik adımında seçilir, çünkü linkin uzunluğu SMS sınırına dahildir. Kaydedilince her kanal yeniden
  kontrol edilir. Kaydedilmemiş bir link değişikliği kaydedilmemiş metin gibi sayılır: "Kontrole geç" bekler, sayfadan
  çıkmak önce sorar. Hâlâ süren bir kayıt da kaydedilmemiş sayılır, çünkü cevabı saklanan değeri değiştirir.
  "Kaydedildi" yalnızca kaydedilen değerler için gösterilir.
- **Gezinme:**
  - Adım çubuğu, kampanyanın durumunun izin verdiği adımları açar: içerik kitle ister, kontrol seçilen her kanalın
    içeriğini ister.
  - Kampanya listesi, içeriği hazır olan ya da onaylanmış kampanyayı kontrol adımında, diğerlerini kitle adımında
    açar. Bu yüzden bir kampanyayı açmak hiçbir zaman üretim başlatmaz.
  - "Kontrole geç", seçilen her kanalın kayıtlı içeriği olunca ve kaydedilmemiş değişiklik yokken aktiftir.
- İki kanal aşağı yukarı aynı anda bittiğinde içerik adımı kampanyayı yeniden okur; böylece geç gelen cevap diğer
  kanalın içeriğini gizleyemez.

**Neden:**
- Pazarlamacı metnin yazılışını görür, başarısız olanı baştan başlamadan düzeltebilir ve her alıcının mesajının
  sığıp sığmadığını her zaman bilir.
- M6'da alıcı listesini sabitlemeden onay vermek, hiçbir şey yapmayan "onaylı" kampanyalar oluştururdu ve M8'de onayın
  anlamı değişirdi.

---

## D-83: Sahte sağlayıcı ve sağlayıcı adaptörü

**Durum:** Kabul edildi · 2026-11-30

**Karar:**
- **Servis (D-44):**
  - `mock-provider` compose servisi aynı imajı ve kodu kullanır. En fazla 40 işçili kendi php-fpm havuzunda çalışır;
    nginx onu 8081 portundan sunar.
  - Rotaları rol belirler. `MOCK_PROVIDER=true` olan konteyner yalnızca sağlayıcının rotalarını, uygulama yalnızca
    kendi rotalarını yükler. Testler ikisini birden yükler; böylece iki taraf birbirine karşı test edilebilir.
  - Kod `app/MockProvider` altındadır ve uygulamanın başka hiçbir parçasını kullanmaz.
- **Saklama:**
  - Sağlayıcı tablolarını aynı PostgreSQL sunucusunda, kendi bağlantısıyla ayrı bir `scc_provider` veritabanında
    tutar. Uygulama bu veritabanını hiç okumaz.
  - Veri volume'u daha önce oluşturulmuşsa veritabanını init servisi oluşturur.
- **API:**
  - `POST /v1/sms` ile `{to, text, metadata}` ve `POST /v1/email` ile `{to, subject, preheader, html, metadata}`.
  - `Idempotency-Key` başlığı zorunludur. Tekrarlanan bir anahtar ilk cevabı döner ve yeni bir şey kaydetmez (D-18).
    Sağlayıcının daha önce kabul ettiği bir anahtar, herhangi bir hata taklit edilmeden önce cevaplanır.
  - `GET /v1/messages/{key}` o anahtarlı bir mesajın kabul edilip edilmediğini söyler.
  - Cevaplar: sağlayıcının kimliğiyle `202`; geçersiz istek ya da alıcı için `422`; `Retry-After` ile `429`; `503`;
    `500`/`504`.
- **Uygulamanın bir cevabı nasıl okuduğu:**

  | Cevap | Sonuç |
  |---|---|
  | 2xx | gönderildi |
  | 408 ve 429 dışındaki 4xx | kalıcı olarak reddedildi |
  | 429 | hız sınırı, `Retry-After` kadar beklenir |
  | bağlantı yok (cURL 6/7), 503, 408 | gönderilmedi, tekrar denemek güvenli |
  | 500, 502, 504, cevap beklenirken timeout | belirsiz |

  500 "geçici" değildir: sağlayıcı hata vermeden önce mesajı almış olabilir. Belirsiz bir denemeden sonraki deneme
  önce `GET /v1/messages/{key}` sorar:
  - Mesaj sağlayıcıdaysa gönderilmiş sayılır ve tekrar gönderilmez.
  - Yoksa ya da sorgu başarısız olursa mesaj aynı anahtarla tekrar gönderilir. Mesajı almış bir sağlayıcı ilk cevabını
    tekrar döner.
- **Taklit edilen hatalar:**
  - İstek başına varsayılan oranlar:

    | Hata | Oran |
    |---|---|
    | 429 | %1 |
    | 503 | %0,5 |
    | Kaydetmeden önce 500 | %1 |
    | Kaydettikten sonra 500 | %1 |
    | Kaydetmeden önce timeout | %0,25 |
    | Kaydettikten sonra timeout | %0,25 |

  - "Kaydettikten sonra" mesajı alır ama cevabı kaybeder.
  - Adreslerin %1'i geçersizdir. Hangisinin geçersiz olduğunu adresin hash'i belirler; aynı alıcı her zaman aynı
    cevabı alır.
  - Gecikme 30–200 ms'dir. Timeout 6 sn sonra cevap verir; uygulama 5 sn bekler.
  - `MOCK_PROVIDER_FAILURES=off` sunumlar için bütün hataları kapatır. Testler hatalar kapalı çalışır ve ihtiyaç
    duyduklarını kendileri ayarlar.
- **Senaryolar:**
  - Bir alıcı için sonuçlar sıraya konabilir, örneğin `["rate_limited", "accepted"]`. Bu, `POST /mock/scenarios` ile
    ya da doğrudan testlerde yapılır. Sıradaki sonuçlar rastgele taklitten önce kullanılır ve diğer alıcıları
    etkilemez.
  - Testler, deneme deneme, sağlayıcıda mesajın en fazla bir kez bulunduğunu doğrular:
    - 429 ardından gönderim
    - 503 ardından gönderim
    - kaydetmeden önce ya da sonra 500
    - kaydetmeden önce ya da sonra timeout
    - başarısız sorgu
    - geçersiz numara
    - üst üste beş 500
    - bağlantı yok
- **Gelen kutusu:** http://localhost:8081, kabul edilen her mesajı en yeniden eskiye listeler. Kanala ve kampanyaya
  göre süzülebilir; email sandbox'lı bir iframe içinde gösterilir. Her mesaj kampanyasının adıyla gösterilir. Uygulama
  bu adı kampanya ID'siyle birlikte mesajın `metadata` alanında gönderir, çünkü sağlayıcı uygulamanın veritabanını hiç
  okumaz. Adlar gönderilmeye başlamadan önce kabul edilen mesajlarda kampanya ID'si görünür. Alıcının adı da aynı yolla
  (`recipient_name`) gönderilir ve adresin yanında gösterilir; yalnızca mesajın kendi kanalının adresi gönderilir.
  Yerelde çalışan sahte bir dış servis olduğu için giriş istemez.
- **Uygulama tarafı (Delivery modülü):**
  - `MessageProvider`'ı uygulayan `HttpMessageProvider`, 5 sn bekleme süresiyle ve mesajın kimliğini idempotency key
    olarak kullanarak gönderir.
  - `DeliveryAttempt` tek bir denemeyi, belirsiz bir denemeden sonraki sorgu dahil yürütür.
  - Denemeleri saymak, aralarında beklemek ve hız sınırı M8'in işidir (D-42).
- **Kapasite, geliştirme ortamının sınırı olarak kabul edildi:**
  - Docker Desktop for Windows'ta, kaynak kod bind mount ile bağlıyken, Docker ağının içinden 40 paralel istekle
    ölçüldüğünde sağlayıcı saniyede yaklaşık 45–50 mesaj alıyor. Boş sağlık ucu saniyede yaklaşık 118 istek alıyor;
    sınır, Laravel'in her istekte yeniden başlaması.
  - Gönderim tarafı (Horizon işçileri) sürekli çalıştığı için etkilenmez.
  - Kanal başına gönderim sınırı (D-12) ayarlanabilir; varsayılanı saniyede 50 mesajdır (D-84). Bu, case'in en fazla
    100 şartının içindedir ve sınırın tutulduğunu testler doğrular.

**Neden:**
- Ayrı süreç ve veritabanı gerçek bir dış servisin sınırını korur.
- 500 ve timeout'u belirsiz saymak ve bunu sorgu ile idempotency key'le çözmek, sağlayıcı istek ortasında hata verse
  bile "aynı mesaj aynı kişiye iki kez gitmez" kuralını korur.
- Sıraya konan senaryolar her tekrar deneme yolunu yalnızca olası değil, test edilebilir ve gösterilebilir kılar.

---

## D-84: Onay, zamanlama ve kuyruklu gönderim

**Durum:** Kabul edildi · 2026-11-30 · Güncellendi 2026-11-30 (QA incelemesinden sonra iptal, sessiz saatler ve belirsiz mesajlar)

**Karar:**
- **Kapsam (M8):**
  - Kampanya başına tek gönderim. Çoklu gönderim P1 ile gelir (D-08).
  - İki mod: hemen ve ileri tarihli. Kullanım saatlerine göre gönderim P5 ile gelir (D-21).
  - Sessiz saatler varsayılan olarak Türkiye saatiyle 22:00–09:00'dur ve pazarlamacı onay sırasında değiştirebilir.
    Başlangıç ve bitiş aynıysa sessiz saat uygulanmaz.
  - `SendPlanner`, sessiz saatlere denk gelen başlangıcı sessiz saatlerin bitişine kaydırır.
    `POST /api/campaigns/{id}/plan` gönderim zamanını ve kaydırılıp kaydırılmadığını hiçbir şey kaydetmeden gösterir
    (D-25).
- **Onay** (`POST /api/campaigns/{id}/approve`), kampanya satırı kilitli olarak tek bir veritabanı transaction'ında
  çalışır:
  - Yalnızca `content_ready` durumundaki kampanya onaylanabilir. Onaylanmış bir kampanyayı yeniden onaylamak onu
    değiştirmeden döndürür (D-18, 4. katman).
  - İçerik tüm alıcılara karşı bir kez daha kontrol edilir. Sınırı aşan herhangi bir metin onayı
    `approval_blocked` ile durdurur ve hiçbir şey oluşturulmaz (D-07).
  - Alıcılar ve her kişinin ürünü `campaign_recipients` tablosunda sabitlenir (D-41). Her mesaj için gönderim zamanıyla
    birlikte bir `deliveries` satırı oluşturulur (D-15). Bu satırın ID'si sağlayıcının idempotency key'idir.
  - Kampanya `scheduled` olur ve kilitlenir. Kural, içerik ve link uçları 409 `campaign_locked` döner; önizlemeler
    çalışmaya devam eder.
  - Onaydan sonra önizlemeler ve kontroller, mesajları kuran kodla aynı yoldan, onayda sabitlenen alıcıları ve her
    birinin sabitlenen ürününü okur (D-31). Kural ya da müşterilerin davranışı o arada ne olursa olsun, tam olarak
    gönderilecek olanı gösterirler.
  - Kural, içerik ya da linkteki her değişiklik, yazmadan önce kampanya satırını kilitler ve durumu yeniden kontrol
    eder. Onaydan önce başlayıp onaydan sonra biten bir değişiklik, örneğin hâlâ süren bir üretim, `campaign_locked`
    ile reddedilir. Bu değişiklik onaylanan içeriği değiştiremez, kampanyayı düzenlenebilir bir duruma da geri
    döndüremez.
- **Durumlar:**
  - Kampanya: `draft → audience_ready → content_ready → scheduled → sending → completed` ya da `cancelled`.
  - Mesaj: `scheduled → queued → sending → sent`. Ayrıca `retry_wait`, `failed`, `skipped` (izin geri çekildi) ya da
    `cancelled` olabilir.
- **İptal** (`POST /api/campaigns/{id}/cancel`):
  - Henüz sağlayıcıya iletilmemiş mesajlar (zamanı bekleyen, kuyrukta olan, yeniden denemeyi bekleyen) iptal edilir.
  - Son denemesi belirsiz olan mesaj sağlayıcıya ulaşmış olabilir; bu yüzden körü körüne iptal edilmez. İşçi hemen
    sağlayıcıya sorar: sağlayıcıda varsa `sent`, yoksa `cancelled` olur.
  - O anda gönderilmekte olan mesaj tamamlanır ve sonucu kaydedilir, ama asla yeniden gönderilmez. 429 ya da
    "gönderilmedi" cevabından sonra `cancelled` olur; belirsiz bir cevaptan sonra yukarıdaki gibi sağlayıcıya sorulur.
  - Yeniden iptal etmek hiçbir şeyi değiştirmez.
- **Gönderim hızı (D-12):**
  - Varsayılan, kanal başına saniyede 50, toplamda 100 mesajdır. `DELIVERY_RATE_PER_SECOND` ile değiştirilebilir; en
    fazla 100'dür.
  - Sınır tüm kampanyalar için ortaktır.
  - İki katmanda uygulanır:
    1. Dispatcher (`deliveries:dispatch`, her saniye, `FOR UPDATE SKIP LOCKED`, D-43) zamanı gelen mesajları kanalın
       kuyruğuna (`sms`, `email`) taşır. Her kuyrukta en fazla bir saniyelik iş bekletir. Sağlayıcı hızdan yavaş
       kaldığında geri kalanı Redis'te birikmek yerine sırasıyla veritabanında bekler.
    2. İşçi, sağlayıcıyı çağırmadan hemen önce gönderimleri eşit aralıklarla dağıtan bir Redis limiter'dan (GCRA) yer
       alır. Saniyede 50'de her 20 ms'de bir gönderim başlayabilir. Redis'in kendi saati kullanılır; bu sayede hiçbir
       saniye sınırı aşmaz ve sağlayıcıya ani yığılma gitmez.
- **Bir mesajın gönderimi:**
  1. İşçi mesajı yükler.
  2. Son deneme belirsizse önce sağlayıcıya sorar (D-83). Mesaj sağlayıcıdaysa o arada ne değişmiş olursa olsun `sent`
     olur ve başka bir şey yapılmaz. Sormak bir gönderim denemesi sayılmaz.
  3. Yeni bir gönderimin başlayıp başlayamayacağına karar verir. Kampanya iptal edildiyse (`cancelled`), izin geri
     çekildiyse (`skipped`, kural 5) ya da metin artık sınırı aşıyorsa (`text_too_long` ile `failed`; asla
     kısaltılmaz) başlamaz. Sağlayıcı mesajın kendisinde olup olmadığını söyleyemediyse mesaj yanlış olabilecek bir
     durumla kapatılmaz; sağlayıcıya daha sonra yeniden sorulur. Bu bir deneme sayılır; deneme hakkı kalmayınca mesaj
     belirsiz olarak başarısız olur (D-18).
  4. Metni onayda sabitlenen ürün ve müşterinin güncel adıyla oluşturur (D-31, D-41).
  5. Gönderim sırası alır. En fazla 1 sn bekler; daha uzun bir bekleme işi kuyruğa geri gönderir.
  6. Kampanyanın sessiz saatlerini kontrol eder. Sessiz saatler başladıysa, örneğin iş geç çalıştığı için, mesaj
     bitişlerini bekler. Bu bir deneme sayılmaz.
  7. Mesajı tek bir `UPDATE` ile `queued` durumundan `sending` durumuna alır ve deneme sayısını bir artırır (D-18,
     2. katman). İptal edilmiş bir kampanyanın mesajı alınamaz; aynı ifade izni de yeniden kontrol eder. Böylece
     sağlayıcıya sorulurken ya da işçi gönderim sırası beklerken geri çekilen izne uyulur (kural 5). Mesaj
     alınamazsa, sağlayıcıda olup olmadığı hâlâ bilinmiyorsa dışında, `cancelled` ya da `skipped` olarak kapatılır.
  8. Sağlayıcıyı çağırır. Sağlayıcı mesajın kendisinde olup olmadığını söyleyemediyse mesaj aynı anahtarla yeniden
     gönderilir; mesaj sağlayıcıdaysa sağlayıcı ilk cevabını döner.
  9. Sonucu kaydeder.
- **Sonuçlar ve yeniden denemeler (D-18, D-42):**

  | Sonuç | Ne olur |
  |---|---|
  | Gönderildi | `sent` |
  | Reddedildi | Hemen `failed` |
  | 429 | `Retry-After` kadar bekler; deneme sayılmaz |
  | Gönderilmedi ya da belirsiz | `retry_wait`, ardından yaklaşık 5 sn, 20 sn, 1 dk, 3 dk ve 10 dk (±%20), varsa `Retry-After` eklenerek |
  | 5 deneme kullanıldı | `failed` |

  - Yeniden denemeler kuyruk üzerinden değil, `deliveries` tablosu üzerinden yürür.
  - Her yeniden deneme zamanı kampanyanın sessiz saatlerinin dışına kaydırılır; böylece bir yeniden deneme kişiye asla
    gece ulaşmaz.
  - Belirsiz bir mesajı sağlayıcıya sormak sessiz saatlerde de yapılabilir, çünkü kişiye hiçbir şey ulaşmaz.
- **Kurtarma:**
  - 120 sn'den uzun süre `sending` durumunda kalan mesaj belirsiz sayılır; bir sonraki denemesi önce sağlayıcıya
    sorar.
  - 300 sn'den uzun süre `queued` durumunda kalan mesaj yeniden kuyruğa alınır.
  - Mesajı alma işlemi atomik olduğu için yinelenen bir iş hiçbir şey yapmaz.
- **Horizon:** Her kanal kuyruğu (`sms`, `email`) için en fazla 10 işçili ayrı bir supervisor.
- **İlerleme:** `GET /api/campaigns/{id}/deliveries/summary` mesaj sayılarını duruma göre, kanal bazında ve toplamda
  verir. Kontrol sayfası bunu her saniye sorgular (D-14).

**Neden:**
- Son kontrol, sabitlenen alıcı listesi ve mesaj satırları tek transaction'da yazılır. Bu yüzden bir onay ya
  tamamen gerçekleşir ya da hiç gerçekleşmez.
- Eşit aralıkta saniyelik bir pencere yoktur; saniyenin ortasında başlayan bir pencere bile sınırın iki katını
  göremez.
- İki katman: dispatcher kuyrukları kısa tutar ve kampanyaları sırasıyla işler. Çağrıdan hemen önceki limiter,
  sınırı tüm işçiler genelinde asıl tutan katmandır.
- Geliştirme ortamında ölçülen bir denemede 707 mesajlık bir kampanya yaklaşık 20 saniyede gönderildi:
  - Darboğaz, kanal başına saniyede yaklaşık 30 mesajla sahte sağlayıcıydı.
  - Hiçbir saniye sınırı aşmadı.
  - Sağlayıcı her mesajı tam bir kez aldı.
  - Belirsiz denemeler sorgu ile çözüldü.

---

## D-85: İzleme, metrikler ve gönderim paneli

**Durum:** Kabul edildi · 2026-11-30

**Karar:**
- **Hazır olma** (`GET /health/ready`, giriş gerekmez, D-61):
  - Veritabanı ve Redis cevap verince 200, vermezse 503 döner. Onlar olmadan hiçbir istek karşılanamaz.
  - Cevap ayrıca Horizon'u (çalışıyor, duraklatıldı ya da çalışmıyor), kuyruk başına işçi süreçlerini ve zamanlayıcıyı
    bildirir. Bunlar yalnızca gönderimi etkiler; bu yüzden uygulamayı "hazır değil" yapmaz.
  - Dispatcher son 10 saniye içinde çalıştıysa zamanlayıcı çalışıyor sayılır. Dispatcher her çalışmasını önbelleğe
    kaydeder.
- **Metrikler** (`GET /metrics`, D-46):
  - Prometheus metin biçimi, `promphp/prometheus_client_php` ile.
  - Sabit bir bearer token (`METRICS_TOKEN`) ile korunur; token tanımlı değilse kimseye cevap vermez (D-61). Token,
    Redis gerektiren her şeyden önce kontrol edilir.
  - Redis ya da veritabanı çalışmıyorsa okuyabildiklerini yine döner; neyin çalışmadığını `scc_up` gösterir.
  - Gönderim sırasında olanlar Redis'te sayılır; böylece her işçi aynı sayılara ekler. Kayıt asla gönderimi bozmaz.
    - sonuca göre sağlayıcı istekleri ve süreleri (histogram)
    - cevaba göre sağlayıcı sorguları
    - gönderim sırası için beklenen süre
    - dispatcher'ın kuyruğa aldığı mesajlar
  - Anlık durum, Prometheus sorduğunda okunur:
    - kanal ve duruma göre mesajlar
    - zamanı gelmiş ama henüz kuyruğa alınmamış mesajlar ve en eskisinin ne kadar beklediği
    - duruma göre kampanyalar
    - kuyruk uzunlukları ve kuyruk başına işçi süreçleri
    - zamanlayıcının son çalışma zamanı
    - `llm_calls` tablosundan LLM çağrıları, token'lar ve bekleme süresi
    - veritabanı, Redis, Horizon ve zamanlayıcı için `scc_up`
  - Metrik adları `scc_` ile başlar.
- **Prometheus sunucusu (D-57):**
  - `prometheus` compose servisi (v3.16) `/metrics`'i her 5 saniyede okur. Arayüzü http://localhost:9090 adresindedir.
  - Uygulama servisi ve Prometheus token'ı aynı compose değişkeninden (`METRICS_TOKEN`) alır. Varsayılanı
    `local-metrics-token`'dır; kabukta ya da `compose.yaml`'ın yanındaki bir `.env` dosyasında değiştirilebilir.
  - Grafana yok.
- **Gönderim paneli** (`GET /api/dashboard`, her saniye sorgulanır, D-14):
  - Kanal başına: son 10 saniyede saniye başına gönderilen mesaj, gönderim sınırıyla birlikte, ve duruma göre bütün
    mesajlar.
  - Yukarıdaki hazır olma raporu.
  - Son onaylanan 20 kampanya: kanal ve duruma göre mesajları, mesajların neden gönderilemediği ve kaç tanesinin
    yeniden denenebileceği.
  - Tıklama, dönüşüm ve gelir, tıklama takibiyle gelir (P4, D-47); ekran bunu açıkça söyler.
- **Başarısız mesajları yeniden deneme** (`POST /api/campaigns/{id}/retry-failed`, D-18):
  - Yalnızca sağlayıcı almadığı ya da söyleyemediği için denemeleri biten mesajlar. Reddedilen alıcı, sınırı aşan metin
    ve geri çekilen izin kalıcıdır; olduğu gibi kalır.
  - Bu mesajlar, kampanyanın sessiz saatlerinin dışında başlayan yeni bir deneme turu alır. Son denemesi belirsiz olan
    mesaj önce sağlayıcıya sorulur; böylece asla iki kez gönderilmez (D-84).
  - Tamamlanmış kampanya `sending` durumuna döner; iptal edilmiş kampanya yeniden denenemez (`campaign_not_retryable`).
  - Gönderim panelinde ve kampanyanın gönderim kartında kullanılabilir.

**Neden:**
- Hazır olma yalnızca her isteğin ihtiyaç duyduğu şeylere bağlıdır; böylece duran bir işçi API'yi kapatmadan raporda
  ve metriklerde görünür.
- Kütüphane Prometheus biçimini ve histogram kurallarını doğru tutar; Redis her işçinin tek bir sayaç kümesine
  eklemesini sağlar.
- Anlık durumu Prometheus sorduğunda veritabanından okumak, ek bir kayıt tutmadan onu kesin tutar.

---

## D-86: Makefile kalır; teslim temiz bir klonda doğrulanır

**Durum:** Kabul edildi · 2026-12-02

**Karar:**
- Makefile projeyi çalıştırmanın kısa yolu olarak kalır: `make up`, `make down`, `make fresh`, `make test`,
  `make test-backend` ve `make test-frontend`. Her hedef düz bir `docker compose` komutudur ve README'de yanında
  yazılıdır; Windows gibi `make` olmayan makineler bu komutları kullanır.
- Teslimden önce proje, değerlendirenin alacağı haliyle kontrol edilir (kural 6):
  - Repo boş bir klasöre klonlanır ve kendi compose proje adıyla başlatılır; böylece geliştirme stack'inden hiçbir
    şey yeniden kullanılmaz.
  - Her hedefin ayrıştırıldığını ve belgelenen komutu çalıştırdığını göstermek için bir konteynerde `make -n`
    çalıştırılır.
  - `make test` komutları temiz klonda çalıştırılır, ardından tarayıcıda demo akışı izlenir.
- Teslim edilen, sonunda `develop`'tan birleştirilen `main` branch'idir (Git iş akışı).

**Neden:** Linux ya da macOS'ta değerlendiren `make` kullanır; Windows'ta değerlendiren aynı komutları `make`
olmadan kullanır. Temiz bir klon, kullanılmış bir geliştirme stack'inin gizlediklerini bulur: git'e girmemiş bir
dosya, yalnızca eski veriyle çalışan bir migration, ilk açılışta başarısız olan bir adım.

---

## D-87: Brief oluşturulduktan sonra düzenlenebilir; elle kural düzenlemesi varsayımları temizler

**Durum:** Kabul edildi · 2026-12-03

**Karar:**
- Kitle adımındaki "Kuralı düzenle" brief'i de düzenlenebilir yapar.
- **Brief değiştiyse:** kaydedince Claude ondan yeni kural, varsayımlar ve link okur. Brief yalnızca o kuralla birlikte
  kaydedilir, böylece ikisi her zaman birbirini anlatır; üretim başarısız olursa eski brief ve kural kalır.
  - API: `POST /api/campaigns/{id}/segment/generate` isteğe bağlı bir `brief` alır (oluştururken olduğu gibi 10–2000 karakter).
  - Kurala şimdi ya da daha önce elle yapılmış değişikliklerin yerini yeni kural alır; arayüz önce onay ister.
  - Değişikliğin zamanı `campaigns.brief_updated_at` alanında tutulur.
- **Yalnızca kural değiştiyse:** kural eskisi gibi kaydedilir ve Claude'un varsayımları temizlenir. Arayüz, önceki kuralı
  anlattıkları için kaldırıldıklarını söyler.
- **Brief değişmeden önce yazılmış içerik** kalır. Kampanya API'si onu `brief_changed` ile işaretler; içerik adımı,
  yeniden üretilene ya da düzenlenip kaydedilene kadar üzerinde bir uyarı gösterir. Onaydaki kontrol sınırları eskisi
  gibi yeniden çalıştırır (D-80).
- Yalnızca onaya kadar; onaydan sonra brief de değişemez (D-84).

**Neden:**
- Varsayımlar Claude'un yazdığı kuralı anlatır. Elle düzenlemeden sonra artık var olmayan bir kuralı anlatırlar ve
  içerik promptu onları Claude'a brief'in onaylanmış yorumu olarak iletirdi (D-80).
- Kuralı yeni brief'ten okumak brief'i, kuralı ve varsayımları tutarlı tutar.
- İçeriği otomatik silmek ya da yeniden yazmak pazarlamacının düzenlemelerini kaybettirir ve LLM çağrısına mal olur;
  uyarı kararı pazarlamacıya bırakır.

---

## D-88: Ekran yerleşimi: yan panel, kanallar için sekmeler ve alt işlem çubuğu

**Durum:** Kabul edildi · 2026-12-03

**Karar:**
- Sayfa en fazla 1280 px genişliğindedir (önceden 960 px); böylece bir adım masaüstünde iki sütun gösterebilir.
- 1024 px'ten itibaren bir adımda bir ana sütun ve sayfa kayarken görünür kalan 360 px'lik bir yan panel bulunur:
  2. adımda kitle büyüklüğü, 4. adımda onay ya da gönderim durumu. 1024 px'in altında panel ana sütunun ardından gelir.
- Sihirbazın her adımı düğmelerini ekranın altındaki tek bir çubukta toplar (`StepActionBar`). İlerleten düğme ikonlu,
  büyük ana düğmedir; diğerleri ikincildir.
- 3. adım alt alta kartlar yerine her kanal için bir sekme gösterir. Her sekme kaydedildi, kaydedilmedi ya da eksik diye
  işaretlenir. Gizli sekmeler yüklü kalır; düzenlemeleri, süren bir üretim ve kaydedilmemiş değişiklik uyarıları sekme
  değişince kaybolmaz. Link hedefi sekmelerin üstünde tek satırdır.
- İkonlar zaten bağımlılık olan `@element-plus/icons-vue`'dan gelir.

**Neden:** Pazarlamacı içerik ve kontrol adımlarında iki üç ekran kaydırmak zorundaydı ve onay düğmesi ilk ekranın
altındaydı. 1536×770 ekranda ölçüldü: içerik 1862 px → 770 px, kontrol 1473 px → 970 px; onay sayfa açılınca görünür.

---

## D-89: Tema: tek bir canlı turuncu vurgu

**Durum:** Kabul edildi · 2026-12-03

**Karar:**
- Görünüm Trendyol'un tasarım dilinden esinlenir ama onu kopyalamaz: Trendyol adı, logosu ya da yerleşimi kullanılmaz.
- Tek bir vurgu rengi, `#f27a1a`, dikkat gerektireni işaretler: ana düğmeler, seçili kanal, aktif sekme, linkler ve
  önemli rakamlar. Geri kalan her şey nötrdür: açık gri sayfa (`#f4f5f7`), çerçevesiz ve yumuşak, geniş gölgeli beyaz kartlar,
  kartlarda 16 px, kontrollerde 8 px köşeler, ayırıcı çizgisi olmayan kart başlıkları, hap şeklinde durumlar. Kural
  koşulları çerçeveli kutular yerine turuncu işaretli, yumuşak gri satırlardır.
- Adım çubuğu uygulamanın kendisinindir: tamamlanan adımlar tikli turuncu dolgulu, mevcut adım turuncu halkalıdır;
  kampanyanın açabildiği bir adım, alt çizgisi olmayan ve üzerine gelince vurgulanan bir düğmedir.
- Uyarılar Element Plus'ın turuncumsu sarısı yerine kehribar (`#e0a100`) kullanır; böylece bir uyarı vurgu rengiyle
  karışmaz. Kanal etiketleri nötr gridir.
- Mock provider'ın gelen kutusu aynı renkleri, kartları ve düğmeleri kullanır. Değerleri kendi sayfasına kopyalar,
  çünkü sağlayıcı uygulamanın hiçbir parçasını kullanmaz (D-44); orada email rozeti vurgu rengiyle karışmasın diye mavidir.
- Hepsi Element Plus'ın CSS değişkenleriyle tek bir dosyada, `frontend/src/assets/theme.css`'te tanımlanır; ekranların
  kendi renkleri yoktur.
- Turuncu üzerindeki düğme yazısı beyaz kalır. Kontrastı 2,8:1'dir, WCAG AA'nın 4,5:1 sınırının altındadır; daha koyu bir
  turuncu (`#c2410c`, 5,2:1) ve turuncu üzerinde koyu yazı (yaklaşık 6,5:1) önerildi, proje sahibi görünümü için canlı
  turuncuyu beyaz yazıyla seçti.

**Neden:** Pazarlamacı ana işlemi bir bakışta bulmalı: tek vurgu rengiyle ekrandaki tek turuncu şey odur. Temanın
değişkenlerde durması sonraki bir değişikliği tek dosyaya indirir.

---

## D-90: Kampanyanın kimlere gitmediği gönderim panelinde listelenir

**Durum:** Kabul edildi · 2026-12-04

**Karar:**
- Panelde başarısız sayılar kırmızıdır ve bir kampanyanın "Gönderilemeyenler" kutusu kırmızı bir düğmedir. Denemeleri
  bitince başarısız olan ya da atlanan mesajların listesini açar (D-85): alıcının adı, o kanalın adresi, kanal, sebep,
  deneme sayısı ve zaman; en yeni önce, sayfa başına 20, kanala göre süzülebilir. Telefonda liste ekranı kaplar.
- API: `GET /api/campaigns/{id}/deliveries/not-sent`, isteğe bağlı `channel` ve `page` ile. Sebep, arayüzün metne
  çevirdiği bir koddur (D-56).
- "Kampanyayı aç" düğmesi her kampanya kartının sol altındadır.
- **Değişti (2026-12-04):** kampanya kartı daha sakin olacak şekilde yeniden tasarlandı. Sonuç büyük sayılar ve küçük
  renkli noktalarla gösterilir (yeşil gönderildi, kırmızı gidemedi, gri iptal, turuncu bekliyor); kırmızı kutu, kartın
  altında aynı listeyi açan tek bir satıra dönüştü ("N mesaj gidemedi", altında sebepler). "Kampanyayı aç" sağ altta
  bir bağlantıdır.
- **Değişti (2026-12-04):** üstteki SMS ve Email kartları kanalın sonuçlarını bir halka grafikte gösterir (gönderildi,
  gidemedi, iptal, bekliyor; aynı renklerle); ortasında sonuçlanan mesajların ne kadarının gönderildiği yazar. Kitle
  ekranındaki kitle kartı, her kanal için kitlenin ne kadarının o kanala izin verdiğini bir halkayla gösterir. Halkalar
  düz SVG'dir; grafik kütüphanesi eklenmedi. İnceleme ekranının gönderim kartı her kanal için aynı halkayı, paneldeki
  her kampanya kartı ise ilerleme çubuğu yerine kampanyanın tamamı için tek bir halka gösterir.

**Neden:** Sayılar kaç mesajın gitmediğini söylüyordu ama kimlere gitmediğini söylemiyordu. Pazarlamacının takip etmek ya
da adresleri düzeltmek için kişileri görmesi gerekir. Liste istendiğinde okunur; böylece panelin her saniyelik
güncellemesi eskisi kadar hafif kalır (D-14).

---

## D-91: Daha zengin seed verisi: 5.000 müşteri, 184 ürün, profiller ve cinsiyet

**Durum:** Kabul edildi · 2026-12-04

**Karar:**
- Seed varsayılan olarak 5.000 müşteri oluşturur (`SEED_CUSTOMERS`, D-49). Testlerde `phpunit.xml` bunu 500'e sabitler.
- DummyJSON'dan 184 ürün (D-66); hepsinin CDN görseli var ve aynı 7 kategoriye dağılır; otomobil ve motosiklet dahil
  edilmez. Katalog, Claude'a giden şema ve ekranlar değişmez.
- Müşterilerin cinsiyeti vardır (`customers.gender`: `female` / `male`) ve adla birlikte seçilir. Katalogda (D-68)
  `in` / `not_in` ile kullanılan bir özelliktir; böylece "kadın müşteriler" gibi bir brief kurala dönüşür. Prompt,
  Claude'dan bunu yalnızca brief bir cinsiyet belirtiyorsa eklemesini ister; sahte LLM "kadın" ve "erkek"i tanır.
  Arayüz Kadın / Erkek gösterir.
- Her müşteriye bir davranış profili atanır: rastgele gezinme (önceki gibi), hareketsiz, sadece bakan, son 30 günde
  sepette birden çok ürün bırakan, sepetinin bir kısmını alan, sepetinin hepsini alan, aynı ürünü tekrar tekrar
  sepete ekleyen, sadık alıcı, son 60 gündür sessiz, tek kategoriye bağlı, pahalı ürünü sepette bırakan.
- Bir test, seed'in bu vakaları ürettiğini kontrol eder. 5.000 müşteriyle seed yaklaşık 30 saniyede yaklaşık 77.000
  olay ve 7.200 sipariş yazar.
- Çalışan bir veritabanını sıfırlarken sağlayıcının kendi veritabanı da temizlenir (D-83):
  `php artisan migrate:fresh --seed --force` öncesinde `php artisan db:wipe --database=provider --force`.

**Neden:** Pazarlamacı kampanyaları gerçekçi vakalarda denemek istiyor: birden çok ürünlü sepetler, kısmen alınmış
sepetler, sessizleşen müşteriler, cinsiyete özel teklifler. 500 müşteri ve 65 ürün bunun için yetersizdi.

---

## D-92: Kampanyanın indirimi email'deki ürün kartlarında gösterilir

**Durum:** Kabul edildi · 2026-12-04

**Karar:**
- Kampanyanın ürünlerde bir indirimi vardır: yok, yüzde indirim (`percent`, 1-90) ya da "X al Y öde"
  (`buy_x_pay_y`, X en fazla 10, Y X'ten küçük). Kampanyada, link hedefinin yanında saklanır (`offer_type`,
  `offer_percent`, `offer_buy`, `offer_pay`, D-79); yalnızca metin tutan içerik alanlarına girmez.
- Claude bunu brief'ten kural ve linkle birlikte okur: segment cevabına dördüncü bir alan, `offer` eklenir (D-74).
  Prompt, indirimi yalnızca brief ürün fiyatlarını düşürüyorsa ister; ücretsiz kargo ya da siparişten tutar indirimi
  indirim sayılmaz. Geçersiz bir indirim kural gibi onarılır (D-40). Sahte LLM "%N" ve "N al M öde"yi tanır.
- Pazarlamacı bunu içerik ekranında linkin altındaki "İndirim" satırından değiştirir (`PUT /api/campaigns/{id}/offer`).
  Link gibi onayda kilitlenir (D-84); metinler yeniden yazılmaz, indirimi kendi cümleleriyle anlatır.
- Email'deki ürün kartları indirimi gösterir (şablon `email-v4`, D-41): yüzde indirimde eski fiyat üstü çizili, indirimli
  fiyat ve görselin üstünde "%N" rozeti; "X al Y öde"de görselin sağ üst köşesinde çapraz bir şerit ("3 AL 2 ÖDE") ve
  normal fiyat. Konumlandırmayı desteklemeyen bir posta istemcisi rozeti görselin üstünde gösterir.
- Önizleme, onay kontrolü ve gönderim aynı render kodunu kampanyanın indirimiyle kullanır (D-31).

**Neden:** Pazarlamacı alıcının kazancı yalnızca metinde değil, ürünlerin üzerinde de görmesini istiyor. Bunun için
yapısal bir indirim gerekir; brief'ten okunması akışı otomatik tutar, içerik ekranındaki satır da pazarlamacının
düzeltmesine izin verir.

---

## Açık konular

Şu anda yok.
