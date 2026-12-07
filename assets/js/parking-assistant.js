(() => {
  'use strict';

  // The supplied widget's local classifier matches questions to MyPark topics.
  const examples = {
    rates: ['parking rates', 'price cost parking', 'how much per hour', 'parking fee', 'kadar parkir', 'harga parkir'],
    estimate: ['estimate parking cost', 'calculate parking total', 'parking cost estimate', 'anggaran parkir', 'kira kos'],
    payment: ['payment methods', 'how do i pay', 'cash card payment', 'paypal sandbox', 'kaedah bayaran', 'cara bayar'],
    hours: ['opening hours', 'operating hours', 'what time do you close', 'open today', 'open overnight', 'waktu operasi', 'waktu buka'],
    availability: ['parking availability', 'how many spaces are free', 'available bays', 'is the lot full', 'petak tersedia', 'petak kosong'],
    parkingGuide: ['how do i park', 'how do i start a parking session', 'book a space', 'cara tempah parkir'],
    help: ['customer support', 'contact support', 'where can i get help', 'faq', 'bantuan pelanggan'],
    cancel: ['cancel parking', 'cancel booking', 'cancellation policy', 'batalkan parkir'],
    wallet: ['how do i use my wallet', 'wallet pin', 'dompet'],
    receipts: ['parking receipt', 'where can i find receipts', 'download receipt', 'resit parkir', 'resit'],
    oku: ['oku verification', 'how do i use oku parking', 'accessible parking', 'pengesahan oku'],
    pass: ['monthly parking pass', 'buy a parking pass', 'renew pass', 'pas parkir bulanan'],
    holiday: ['public holidays', 'holiday parking', 'cuti umum'],
  };
  const phrases = [
    ['availability', /空位|可用车位|剩余车位|满了吗|有(?:没有|冇)?(?:车)?位|\b(?:availability|vacant bays|(?:petak|tempat)(?: parkir)?(?: yang)?(?: masih)? (?:kosong|tersedia)|(?:ada|masih ada) (?:tempat )?(?:parking|parkir))\b|\b(?:available|free) (?:parking )?(?:spots?|bays?|spaces?)\b|\b(?:spots?|bays?|spaces?) (?:are )?available\b/],
    ['cancel', /取消|\b(?:cancel|batal(?:kan)?)\b/], ['receipts', /收据|发票|\b(?:receipts?|resit)\b/],
    ['holiday', /公共假[日期]|\bcuti umum\b/], ['pass', /停车月卡|\b(?:parking pass|pas parkir)\b/],
    ['topup', /充值|儲值|储值|加值|\b(?:top[\s-]*up|(?:tambah|menambah)\s*nilai|reload (?:my |the )?wallet|add (?:money|credit|funds) to (?:my |the )?wallet)\b/],
    ['payment', /付款方式|支付方式|怎么(?:付款|付钱|缴费)|\b(?:nak bayar|cara bayar|bayar macam mana|macam mana bayar|kaedah bayaran|bagaimana (?:saya )?(?:boleh )?(?:membayar|bayar))\b/],
    ['wallet', /钱包|\bdompet\b/], ['hours', /营业时间|开放时间|几点开|几点关|\bwaktu (?:operasi|buka|tutup)\b/], ['help', /客服|帮助/],
    ['estimate', /估算|预计费用/], ['rates', /费率|停车费|多少钱|\b(?:how much (?:to|for) park|berapa (?:harga|kos|untuk))\b/],
    ['parkingGuide', /怎么停车|如何停车|预订车位|\b(?:tempah|menempah) (?:petak |tempat )?parkir\b/],
  ];
  const openingHours = /\b(?:opening hours|operating hours|open(?:s)?|clos(?:e|es|ing)|waktu (?:operasi|buka))\b|营业时间|开放时间|几点开|几点关/;
  const stopWords = new Set('a am an any are at can do does for have how i in is it many me my of on or the there to what when where with would you your'.split(' '));
  const relatedWords = { rates: 'rate', prices: 'price', pricing: 'price', fees: 'fee', charges: 'fee', costs: 'cost',
    spaces: 'space', spots: 'space', spot: 'space', bays: 'space', bay: 'space', methods: 'method',
    receipts: 'receipt', holidays: 'holiday', cancelling: 'cancel', canceled: 'cancel', availability: 'available' };
  const normalize = value => value.toLowerCase().normalize('NFKC');
  const words = value => normalize(value).match(/[\p{L}\p{N}]+/gu) ?? [];
  const malayWords = new Set('ada anda apa atau bagaimana bayar bayaran berapa bila boleh buka cara di dompet dengan harga jam jom kadar kaedah kami ke kena kosong kos lah lagi lokasi macam mahu mana masa masih membayar minit nak parkir pelanggan petak sahaja saya semak sila sudah tempat tempah tempahan tersedia tidak tutup untuk waktu yang ni tak bolehkah bolehkan percuma dibuka resit batal batalkan tolong cari anggaran kira terima kasih hai selamat'.split(' '));
  const englishWords = new Set('a am an any are at available bays book booking buy can cancel charge cost could estimated estimate fee fees for free have hello hey hi how hour hours i is it lot many me methods minute minutes much my near open opening parking pay payment please price rates receipt renew reserve show slot spaces thanks the there this today top up wallet what when where which will would you your'.split(' '));

  function replyLanguage(question, fallback) {
    const text = normalize(question).replace(/哥打京那巴鲁|[亚亞]庇|山打根|斗湖|吉隆坡/g, '');
    if (/\p{Script=Han}/u.test(text)) return 'zh-Hans';
    if (/^(?:zone?\s*[ab]|oku)\s*[?.!]*$/i.test(text.trim())) return fallback;
    if (/\b(?:macam mana|berapa|nak bayar|(?:tambah|menambah)\s*nilai|boleh (?:saya |kah )?cancel|masih ada|ada (?:tempat )?parking|ada (?:tempat )?parkir)\b/.test(text)) return 'ms';
    if (/^\s*top[\s-]*up[?!.\s]*$/.test(text)) return 'en';
    const terms = new Set(words(text));
    const malay = [...terms].filter(term => malayWords.has(term)).length;
    const english = [...terms].filter(term => englishWords.has(term)).length;
    if (malay > 0 && malay >= english) return 'ms';
    return english > 0 ? 'en' : fallback;
  }
  const tokens = value => new Set(words(value).filter(word => !stopWords.has(word))
    .map(word => Object.hasOwn(relatedWords, word) ? relatedWords[word] : word));
  const training = Object.entries(examples).flatMap(([intent, questions]) =>
    questions.map(question => ({ intent, words: tokens(question) })));
  const vocabulary = new Map();
  for (const { intent, words: terms } of training) {
    for (const word of terms) {
      if (!vocabulary.has(word)) vocabulary.set(word, new Set());
      vocabulary.get(word).add(intent);
    }
  }

  function classify(question) {
    const matchedPhrase = phrases.find(([, match]) => match.test(question));
    if (matchedPhrase) return matchedPhrase[0];
    const terms = tokens(question);
    let answer;
    let best = 0.44;
    for (const example of training) {
      let matches = 0;
      for (const word of example.words) {
        if (terms.has(word)) matches += 1 / Math.sqrt(vocabulary.get(word).size);
      }
      const score = matches / Math.sqrt(Math.max(1, terms.size) * example.words.size);
      if (score > best) {
        answer = example.intent;
        best = score;
      }
    }
    return answer;
  }

  const numberWords = 'zero one two three four five six seven eight nine ten eleven twelve'.split(' ');
  const chineseNumbers = { 一: 1, 二: 2, 两: 2, 兩: 2, 三: 3, 四: 4, 五: 5, 六: 6, 七: 7, 八: 8, 九: 9, 十: 10, 十一: 11, 十二: 12 };
  const malayNumbers = 'sifar satu dua tiga empat lima enam tujuh lapan sembilan sepuluh'.split(' ');
  const unit = '(?:hours?|hrs?|h|minutes?|mins?|m)';
  const durationParts = new RegExp(`(-?(?:\\d+(?:\\.\\d+)?|\\.\\d+))\\s*(${unit})(?=\\b|\\d)`, 'g');
  const durationRange = new RegExp(`\\d\\s*(?:${unit}\\b\\s*)?(?:[-–—/]|to|or)\\s*\\d+(?:\\.\\d+)?\\s*${unit}\\b`);

  function readDuration(question) {
    const text = question.replace(/\bhalf (?:an? )?(?:hour|hr)\b|\bsetengah jam\b|半个?小时/g, '30 minutes')
      .replace(/\b(?:a )?quarter (?:of )?(?:an? )?hour\b/g, '15 minutes')
      .replace(/(十一|十二|[一二两兩三四五六七八九十])(?=\s*(?:[个個]?小[时時]|分[钟鐘]))/g, word => chineseNumbers[word])
      .replace(new RegExp(`\\b(${malayNumbers.join('|')})(?=\\s+(?:jam|minit)\\b)`, 'g'), word => malayNumbers.indexOf(word))
      .replace(/\bjam\b|[个個]?小[时時]/g, ' hours ').replace(/\bminit\b|分[钟鐘]?/g, ' minutes ')
      .replace(new RegExp(`\\b(${numberWords.join('|')})\\b`, 'g'), word => numberWords.indexOf(word))
      .replace(/\b(\d+)\s+and a half\s+(hours?|hrs?)\b/g, '$1.5 $2')
      .replace(/\b(?:a|an) (?=hours?\b|minutes?\b)/g, '1 ');
    if (durationRange.test(text) || /\b\d+\s*(?:days?|weeks?|months?|seconds?|hari)\b/.test(text)) return NaN;
    const parts = [...text.matchAll(durationParts)];
    if (!parts.length) return null;
    const units = parts.map(([, , name]) => name.startsWith('h') ? 60 : 1);
    if (new Set(units).size !== parts.length || parts.some(([, amount]) => Number(amount) < 0)) return NaN;
    return parts.reduce((minutes, [, amount], index) => minutes + Number(amount) * units[index], 0);
  }

  function createAssistant(config, translate, loadAvailability, state = {}) {
    const { topics, rates, locations } = config;
    const cappedStart = 8 * 60;
    const cappedEnd = 24 * 60;
    const durations = Object.keys(rates.regular.prices).map(Number);
    const canGroupCappedHours = Object.values(rates).every(({ prices }) => prices[cappedStart] && prices[cappedEnd]
      && prices[cappedStart].amount === prices[cappedEnd].amount);
    const findParking = topics.parkingGuide?.link ?? { href: 'pages/parking/find_parking.php', label: 'Find parking' };
    const matchQuestion = value => normalize(value).trim().replace(/[?.!？。！]+$/u, '').trim();
    const localTopics = new Map(Object.entries(topics).map(([key, topic]) => [matchQuestion(topic.question), key]));
    const response = (message, params, link) => ({ text: translate(message, params), link });
    const phrase = value => ` ${words(value.replace(/(\p{Script=Han})(?=[a-z0-9])/giu, '$1 ')
      .replace(/([a-z0-9])(?=\p{Script=Han})/giu, '$1 ')).join(' ')} `;
    const expandCities = value => phrase(value.replace(/\b(?:k\.?k\.?)\b|亚庇|亞庇|哥打京那巴鲁/g, ' kota kinabalu ')
      .replace(/山打根/g, ' sandakan ').replace(/斗湖/g, ' tawau ').replace(/\b(?:k\.?l\.?)\b|吉隆坡/g, ' kuala lumpur '));
    const zones = { regular: /\bzone?\s*a\b|\buncovered\b|a\s*区/, zone_b: /\bzone?\s*b\b|\bcovered\b|b\s*区/, oku: /\boku\b|无障碍/ };
    const genericLocationWords = new Set(['car', 'lot', 'park', 'parking', 'parkir', 'place', 'centre', 'center']);
    const searchable = locations.map(lot => {
      const name = phrase(lot.name);
      const terms = name.trim().split(' ');
      const compactNames = [];
      const qualifiedNames = [];
      for (let length = 2; length <= terms.length; length++) {
        const prefix = terms.slice(0, length).join('');
        if (prefix.length < 5) continue;
        compactNames.push(` ${prefix} `);
        qualifiedNames.push(` ${[prefix, ...terms.slice(length)].join(' ')} `);
      }
      return { lot, name, terms, compactNames, qualifiedNames, city: expandCities(lot.city ?? '') };
    });

    function matchingLocations(text) {
      const original = phrase(text);
      const expanded = expandCities(text);
      const city = searchable.filter(entry => entry.lot.city && expanded.includes(entry.city));
      const preferCity = entries => {
        const inCity = entries.filter(entry => city.includes(entry));
        return (inCity.length ? inCity : entries).map(entry => entry.lot);
      };
      const exact = searchable.filter(entry => original.includes(entry.name)
        || entry.qualifiedNames.some(name => original.includes(name) || expanded.includes(name)));
      if (exact.length) return { matches: preferCity(exact), exact: true };
      const compact = searchable.filter(entry => entry.compactNames.some(name => original.includes(name)));
      if (compact.length) return { matches: preferCity(compact), exact: true };
      const alias = searchable.filter(entry => expanded.includes(entry.name));
      if (alias.length) return { matches: alias.map(entry => entry.lot), exact: false };
      const candidates = city.length ? city : searchable;
      const partial = candidates.filter(entry => entry.terms.some(term => term.length >= 3
        && !genericLocationWords.has(term) && !entry.city.includes(` ${term} `) && expanded.includes(` ${term} `)));
      return { matches: (partial.length ? partial : city).map(entry => entry.lot), exact: false };
    }

    function pickLocation(matches, retry = false) {
      state.awaitingLocation = true;
      const options = matches.length ? matches : locations;
      return {
        ...response(retry ? 'Location not found. Pick one below or type its full name.'
          : 'Pick a location or type its name.', {}, findParking),
        choices: options.slice(0, 6).map(lot => ({
          label: lot.name, detail: lot.city, action: { kind: 'location', id: lot.id },
        })),
      };
    }

    async function availability(lot) {
      const link = { ...findParking, href: `${findParking.href}?${new URLSearchParams({ q: lot.name })}` };
      try {
        const data = await loadAvailability();
        const bays = data.locations.find(entry => entry.id === lot.id)?.bays;
        const zone = ['regular', 'zone_b'].find(key => bays?.[key]?.capacity > 0) ?? lot.zone;
        if (![zone, 'oku'].every(key => Number.isInteger(bays?.[key]?.available) && bays[key].available >= 0)) throw new Error();
        return { text: lot.name, link, availability: {
          bays: [zone, 'oku'].map(key => ({ label: rates[key].name, count: bays[key].available })),
          checkedAt: data.checkedAt,
        } };
      } catch (_) {
        return response('Can’t load live bays. Try Find parking.', {}, link);
      }
    }

    function estimateReply(minutes, zone, grouped = false) {
      const useRange = grouped && minutes === cappedStart && canGroupCappedHours;
      state.estimate = { minutes, zone, grouped: useRange };
      if (!Object.hasOwn(rates.regular.prices, minutes)) {
        state.estimate.minutes = null;
        const text = minutes == null ? translate('How long will you park?') : config.durationHint;
        const choices = durations.filter(value => !canGroupCappedHours || value <= cappedStart).map(value => {
          const grouped = canGroupCappedHours && value === cappedStart;
          return { label: grouped ? translate('8–24 hours') : rates.regular.prices[value].duration,
            action: { kind: 'estimate', minutes: value, zone, grouped } };
        });
        return { text, choices, choiceLayout: 'duration' };
      }
      const duration = useRange ? translate('8–24 hours') : rates.regular.prices[minutes].duration;
      if (!zone) {
        return { text: translate('Pick a bay type for {duration}.', { duration }),
          choices: Object.keys(rates).map(key => ({ label: rates[key].name, action: { kind: 'estimate', minutes, zone: key, grouped: useRange } })) };
      }
      const { amount } = rates[zone].prices[minutes];
      return response('{zone} · {duration}: about {amount}. Check the final price before booking.',
        { zone: rates[zone].name, duration, amount }, findParking);
    }

    return {
      answer(question, selection, onTopic = () => {}) {
        if (selection?.kind === 'location') {
          if (!config.member) return response('Sign in to check live parking availability.', {}, findParking);
          const lot = locations.find(entry => entry.id === selection.id);
          state.awaitingLocation = false;
          state.estimate = null;
          return lot ? availability(lot) : pickLocation([]);
        }
        if (selection?.kind === 'estimate') {
          state.awaitingLocation = false;
          const zone = Object.hasOwn(rates, selection.zone) ? selection.zone : null;
          return estimateReply(selection.minutes, zone, selection.grouped);
        }
        const text = normalize(question).trim();
        const intent = selection ?? localTopics.get(matchQuestion(text)) ?? classify(text);
        const selectedZones = Object.keys(zones).filter(zone => zones[zone].test(text));
        const { matches, exact } = matchingLocations(text);
        const bay = selectedZones.length === 1 ? selectedZones[0] : selectedZones.length === 0 && matches.length === 1 ? matches[0].zone : null;
        const duration = readDuration(text);
        const estimate = state.estimate;
        const followAvailability = state.awaitingLocation && !intent && duration === null && (matches.length > 0 || !bay);
        const lookingUpLocation = !intent && duration === null && matches.length > 0 && !(estimate?.minutes && !estimate.zone);
        state.awaitingLocation = false;
        if (intent === 'availability' || followAvailability || lookingUpLocation) {
          if (!followAvailability) onTopic('availability');
          state.estimate = null;
          if (!config.member) return response('Sign in to check live parking availability.', {}, findParking);
          if (matches.length === 1 && (exact || followAvailability)) return availability(matches[0]);
          return pickLocation(matches, followAvailability && matches.length === 0);
        }
        const isOpeningHours = intent === 'hours' && (duration === null || openingHours.test(text));
        const isBookingGuide = intent === 'parkingGuide' && duration === null;
        if (intent && topics[intent] && (isOpeningHours || isBookingGuide || !['rates', 'oku', 'hours', 'parkingGuide'].includes(intent))) {
          state.estimate = null;
          onTopic(intent);
          return topics[intent];
        }
        if (intent === 'estimate' && duration === null && !bay) state.estimate = null;
        if (duration !== null || intent === 'estimate' || !intent && estimate && bay) {
          const pendingEstimate = state.estimate;
          if (intent === 'estimate' || !pendingEstimate) onTopic('estimate');
          const minutes = duration ?? pendingEstimate?.minutes;
          const rememberedZone = duration === null || pendingEstimate?.minutes == null ? pendingEstimate?.zone : null;
          const zone = selectedZones.length > 1 ? null : bay ?? rememberedZone;
          return estimateReply(minutes, zone, duration === null && pendingEstimate?.grouped);
        }
        state.estimate = null;
        if (intent === 'oku' && topics.oku) {
          onTopic('oku');
          return topics.oku;
        }
        if (intent === 'rates' && topics.rates) {
          onTopic('rates');
          return topics.rates;
        }
        if (!intent && bay) {
          onTopic('rates');
          return response('{zone} — {rate}', { zone: rates[bay].name, rate: rates[bay].label }, findParking);
        }
        onTopic('unmatched');
        return response('Try asking about rates, available bays or wallet top-ups.', {}, topics.help.link);
      },
    };
  }

  globalThis.ParkingAssistant = { createAssistant, replyLanguage };
})();
