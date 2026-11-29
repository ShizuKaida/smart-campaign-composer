// All UI texts live here (D-55, D-56). The backend returns keys and error codes; this file turns them into Turkish.
// Placeholders such as {city} are filled by formatText() in ./messages.ts.

export const tr = {
  appTitle: 'Smart Campaign Composer',

  common: {
    save: 'Kaydet',
    cancel: 'Vazgeç',
    retry: 'Tekrar dene',
    loading: 'Yükleniyor…',
    back: 'Geri',
    next: 'Devam',
    edit: 'Düzenle',
    delete: 'Sil',
    add: 'Ekle',
    confirm: 'Onayla',
    comingSoon: 'Yakında',
  },

  auth: {
    title: 'Giriş yap',
    email: 'Email',
    password: 'Parola',
    submit: 'Giriş yap',
    logout: 'Çıkış yap',
  },

  nav: {
    campaigns: 'Kampanyalar',
    newCampaign: 'Yeni kampanya',
  },

  campaignList: {
    title: 'Kampanyalar',
    empty: 'Henüz kampanya yok.',
    untitled: 'Adsız kampanya',
    columns: {
      name: 'Kampanya',
      channels: 'Kanallar',
      status: 'Durum',
      createdAt: 'Oluşturulma',
    },
  },

  wizard: {
    progress: 'Adım {current}/{total}',
    steps: {
      brief: 'Brief ve kanallar',
      audience: 'Kitle',
      content: 'İçerik',
      approval: 'Onay',
    },
  },

  briefStep: {
    title: 'Yeni kampanya',
    nameLabel: 'Kampanya adı (isteğe bağlı)',
    briefLabel: 'Brief',
    briefPlaceholder:
      "Örnek: Son 30 günde sepetine ürün ekleyip alışveriş yapmayan İstanbul'daki kullanıcılara %30 indirim hatırlatması gönder. Samimi ama kısa olsun.",
    channelsLabel: 'Kanallar',
    channelsHint: 'İçerik yalnızca seçtiğiniz kanallar için üretilir.',
    submit: 'Kaydet ve kitleyi oluştur',
    errors: {
      briefTooShort: 'Brief en az {min} karakter olmalı.',
      briefTooLong: 'Brief en fazla {max} karakter olabilir.',
      channelsRequired: 'En az bir kanal seçin.',
    },
  },

  audienceStep: {
    title: 'Kitle',
    generating: 'Kitle kuralı oluşturuluyor…',
    regenerate: 'Yeniden üret',
    regenerateConfirm:
      'Elle yaptığınız değişiklikler kaybolacak. Kuralı yeniden üretmek istiyor musunuz?',
    edit: 'Kuralı düzenle',
    rule: 'Kural',
    assumptions: 'Varsayımlar',
    noAssumptions: 'Belirtilen bir varsayım yok.',
    fakeLlm: 'Sahte LLM',
    fakeLlmHint: 'Bu kural API key olmadan çalışan sahte LLM ile üretildi.',
    manual: 'Elle düzenlendi',
    audience: 'Kitle büyüklüğü',
    total: 'Kurala uyan müşteri',
    reachable: '{channel} izni olan',
    startEmpty: 'Kuralı elle oluştur',
    generationFailed: 'Kural oluşturulamadı',
  },

  editor: {
    title: 'Kural düzenleyici',
    match: 'Eşleşme',
    addCondition: 'Koşul ekle',
    addGroup: 'Grup ekle',
    remove: 'Kaldır',
    conditionTypes: {
      attribute: 'Müşteri alanı',
      event: 'Davranış',
      sequence: 'Sıralama',
    },
    field: 'Alan',
    operator: 'Operatör',
    value: 'Değer',
    min: 'En az',
    max: 'En fazla',
    cities: 'Şehirler',
    event: 'Olay',
    withinDays: 'Son kaç gün',
    aggregate: 'Ölçüm',
    categories: 'Kategoriler',
    anyCategory: 'Tüm kategoriler',
    first: 'Önce',
    notFollowedBy: 'Sonra yapmamış',
    sameProduct: 'Aynı ürün için',
    followUpDays: 'Kaç gün içinde (boş: bugüne kadar)',
    depthLimit: 'Gruplar en fazla {max} seviye iç içe olabilir.',
    conditionLimit: 'Bir kuralda en fazla {max} koşul olabilir.',
    liveCount: 'Canlı kitle',
    countUnavailable: 'Kural geçerli olduğunda kitle burada hesaplanır.',
    checking: 'Kontrol ediliyor…',
    invalid: 'Kural geçersiz; kaydetmeden önce işaretli yerleri düzeltin.',
  },

  channels: {
    sms: 'SMS',
    email: 'Email',
  },

  status: {
    draft: 'Taslak',
    audience_ready: 'Kitle hazır',
    content_ready: 'İçerik hazır',
  },

  catalog: {
    attributes: {
      city: 'Şehir',
      age: 'Yaş',
      days_since_signup: 'Üyelik süresi (gün)',
    } as Record<string, string>,
    operators: {
      eq: 'eşit',
      gt: 'büyük',
      gte: 'en az',
      lt: 'küçük',
      lte: 'en fazla',
      between: 'arasında',
      in: 'şunlardan biri',
      not_in: 'şunlardan biri değil',
    },
    events: {
      product_view: 'Ürün görüntüleme',
      cart_add: 'Sepete ekleme',
      purchase: 'Sipariş',
    },
    aggregates: {
      count: 'Sayısı',
      total_amount: 'Toplam tutarı (TL)',
    },
    matches: {
      all: 'Tümü',
      any: 'Herhangi biri',
      none: 'Hiçbiri',
    },
    categories: {
      electronics: 'Elektronik',
      beauty: 'Kozmetik',
      home: 'Ev ve yaşam',
      fashion: 'Giyim',
      shoes_and_accessories: 'Ayakkabı ve aksesuar',
      sports: 'Spor',
      groceries: 'Market',
    } as Record<string, string>,
  },

  // Sentences that describe a rule in plain Turkish (src/segment/describe.ts).
  describe: {
    group: {
      all: 'Aşağıdakilerin tümü',
      any: 'Aşağıdakilerden en az biri',
      none: 'Aşağıdakilerin hiçbiri',
    },
    attribute: {
      in: '{field}: {values}',
      not_in: '{field}: {values} dışında',
      eq: '{field}: {value}',
      gt: '{field}: {value} üzeri',
      gte: '{field}: en az {value}',
      lt: '{field}: {value} altı',
      lte: '{field}: en fazla {value}',
      between: '{field}: {min}–{max} arası',
    },
    comparison: {
      eq: '{value}',
      gt: '{value} üzeri',
      gte: 'en az {value}',
      lt: '{value} altı',
      lte: 'en fazla {value}',
    },
    eventNouns: {
      product_view: 'ürün görüntüleme',
      cart_add: 'sepete ekleme',
      purchase: 'sipariş',
    },
    event: {
      none: 'Son {days} günde hiç {event} yok',
      some: 'Son {days} günde en az bir {event}',
      count: 'Son {days} günde {event} sayısı {comparison}',
      total: 'Son {days} günde toplam sipariş tutarı {comparison} TL',
    },
    filters: {
      categories: '({categories})',
      products: '({count} seçili ürün)',
    },
    sequence: {
      template: 'Son {days} günde {first}, sonra {followUp}',
      first: {
        product_view: 'ürün görüntülemiş',
        cart_add: 'sepete ürün eklemiş',
        purchase: 'sipariş vermiş',
      },
      notFollowedBy: {
        product_view: 'ürün görüntülememiş',
        cart_add: 'sepete eklememiş',
        purchase: 'satın almamış',
      },
      notFollowedBySameProduct: {
        product_view: 'aynı ürünü görüntülememiş',
        cart_add: 'aynı ürünü sepete eklememiş',
        purchase: 'aynı ürünü satın almamış',
      },
      within: '({days} gün içinde)',
    },
  },

  // Messages for every error code the backend or the HTTP layer returns (D-56, D-62, D-70, D-74, D-77).
  errors: {
    invalid_credentials: 'Email ya da parola hatalı.',
    too_many_attempts: 'Çok fazla deneme yaptınız. {retry_after} saniye sonra tekrar deneyin.',
    unauthenticated: 'Oturumunuz sona erdi. Lütfen yeniden giriş yapın.',
    validation_failed: 'Formdaki alanları kontrol edin.',
    network_error: 'Sunucuya ulaşılamadı. Bağlantınızı kontrol edin.',
    http_error: 'Beklenmeyen bir hata oluştu (HTTP {status}).',
    unexpected_error: 'Beklenmeyen bir hata oluştu. Sayfayı yenileyip tekrar deneyin.',
    invalid_segment_rule: 'Kural geçersiz.',
    segment_generation_failed:
      "Brief geçerli bir kurala çevrilemedi. Brief'i düzenleyip tekrar deneyebilir ya da kuralı elle oluşturabilirsiniz.",
    llm_refused: "Claude bu isteği yanıtlamayı reddetti. Brief'i düzenleyip tekrar deneyin.",
    llm_unavailable: "Claude'a şu an ulaşılamıyor ({reason}). Biraz sonra tekrar deneyin.",
    invalid_json: 'Yanıt geçerli JSON değil.',
    missing_rule: 'Kural eksik.',
    invalid_structure: 'Biçim hatalı.',
    unknown_field: 'Bilinmeyen alan: {field}.',
    operator_not_allowed: 'Bu alan için bu operatör kullanılamaz.',
    invalid_value: 'Değer geçersiz.',
    unknown_city: 'Bilinmeyen şehir: {city}.',
    unknown_category: 'Bilinmeyen kategori: {category}.',
    unknown_product: 'Bilinmeyen ürün: {product_id}.',
    unknown_event: 'Bilinmeyen olay: {event}.',
    aggregate_not_allowed: 'Bu olay için bu ölçüm kullanılamaz.',
    window_out_of_range: 'Gün sayısı {min} ile {max} arasında olmalı.',
    invalid_sequence: 'Sıralamadaki iki olay aynı olamaz.',
    too_deep: 'Gruplar en fazla {max} seviye iç içe olabilir.',
    too_many_conditions: 'Bir kuralda en fazla {max} koşul olabilir.',
    empty_group: 'Grup boş olamaz; en az bir koşul ekleyin.',
    missing_link: 'Link hedefi eksik.',
    missing_category: 'Bir kategori seçilmeli.',
    // Content (D-07, D-32, D-79, D-80)
    audience_not_ready: 'Önce kampanyanın kitlesini oluşturun.',
    channel_not_selected: 'Bu kanal kampanya için seçilmemiş.',
    content_generation_failed:
      'İçerik kurallara uygun üretilemedi. Tekrar deneyebilir ya da metni elle düzenleyebilirsiniz.',
    invalid_content: 'İçerik geçersiz.',
    missing_content: 'İçerik eksik.',
    unknown_variable: 'Bilinmeyen değişken: {{{variable}}}.',
    html_not_allowed: 'Metinde HTML kullanılamaz.',
    url_not_allowed: 'Metne link yazılamaz; link otomatik eklenir.',
    empty_field: 'Bu alan boş olamaz.',
    too_many_paragraphs: 'En fazla {max} paragraf olabilir.',
    field_too_long: 'En fazla {limit} karakter olabilir; şu an {length} karakter.',
    text_too_long:
      'Kişiselleştirme sonrası {recipients} alıcıda {limit} karakteri aşıyor. En uzun metin {longest} karakter. Metni en az {shorten_by} karakter kısaltın.',
    recipient_not_in_audience: 'Seçilen müşteri bu kanalın kitlesinde değil.',
    content_not_found: 'Bu kanal için henüz içerik yok.',
    no_recipients: 'Bu kanalda ulaşılabilecek alıcı yok.',
    link_not_allowed: '{host} adresine link verilemez; yalnızca mağaza adresleri kullanılabilir.',
  } as Record<string, string>,

  llmUnavailableReasons: {
    rate_limited: 'istek sınırına ulaşıldı',
    authentication_failed: 'API key geçersiz',
    timeout: 'zaman aşımı',
    connection_failed: 'bağlantı kurulamadı',
    provider_error: 'sağlayıcı hatası',
  } as Record<string, string>,

  unknownError: 'Bir hata oluştu ({code}).',
}
