// 4c (Paket A) — Kategorie-Presets für die Overpass-Suche, angelehnt an das
// iD Tagging Schema (openstreetmap/id-tagging-schema, ISC). Bewusst ein
// KURATIERTES, lokal mitgeliefertes Subset tour-relevanter Kategorien (No-Build,
// offline, klein) statt des kompletten Schemas. Jeder Eintrag:
//   key    – stabiler Bezeichner
//   icon   – Emoji als Marker/Chip-Symbol (dependency- und lizenzfrei; später
//            gegen Maki/Temaki-SVG austauschbar, Feld bleibt gleich)
//   filter – Overpass-Filterfragment (von UNS vorgegeben → direkt in die Query)
//   label  – Anzeigename je UI-Sprache (de/en/fr/es)
//   terms  – zusätzliche Such-Aliasse je Sprache (für die Suchfeld-Erkennung,
//            Paket A2); der Label selbst wird immer mitgematcht
//
// Erweitern: einfach Zeilen ergänzen. Mehrere Tag-Werte als Regex
// (z. B. `["amenity"~"^(bar|pub)$"]`).

import { getLang } from './map-i18n.js';

export const OVERPASS_PRESETS = [
  { key: 'viewpoint', icon: '🔭', filter: '["tourism"="viewpoint"]',
    label: { de: 'Aussichtspunkte', en: 'Viewpoints', fr: 'Points de vue', es: 'Miradores' },
    one: { de: 'Aussichtspunkt', en: 'Viewpoint', fr: 'Point de vue', es: 'Mirador' },
    terms: { de: ['aussicht', 'panorama'], en: ['overlook', 'lookout'], fr: ['belvédère'], es: [] } },
  { key: 'attraction', icon: '⭐', filter: '["tourism"="attraction"]',
    label: { de: 'Sehenswürdigkeiten', en: 'Attractions', fr: 'Attractions', es: 'Atracciones' },
    terms: { de: ['sehenswürdigkeit'], en: ['sight'], fr: ['curiosité'], es: ['lugar de interés'] } },
  { key: 'museum', icon: '🏛️', filter: '["tourism"="museum"]',
    label: { de: 'Museen', en: 'Museums', fr: 'Musées', es: 'Museos' },
    terms: { de: [], en: [], fr: [], es: [] } },
  { key: 'artwork', icon: '🎨', filter: '["tourism"="artwork"]',
    label: { de: 'Kunstwerke', en: 'Artworks', fr: 'Œuvres d’art', es: 'Obras de arte' },
    one: { de: 'Kunstwerk', en: 'Artwork', fr: 'Œuvre d’art', es: 'Obra de arte' },
    terms: { de: ['kunst', 'skulptur', 'statue'], en: ['art', 'sculpture', 'statue'], fr: ['art', 'sculpture'], es: ['arte', 'escultura'] } },
  { key: 'information', icon: 'ℹ️', filter: '["tourism"="information"]',
    label: { de: 'Infotafeln', en: 'Information', fr: 'Informations', es: 'Información' },
    one: { de: 'Infotafel', en: 'Information', fr: 'Panneau d’information', es: 'Panel informativo' },
    terms: { de: ['info', 'tafel', 'karte'], en: ['info', 'board', 'map'], fr: ['info', 'panneau'], es: ['info', 'panel'] } },
  { key: 'picnic', icon: '🧺', filter: '["tourism"="picnic_site"]',
    label: { de: 'Picknickplätze', en: 'Picnic sites', fr: 'Aires de pique-nique', es: 'Áreas de pícnic' },
    one: { de: 'Picknickplatz', en: 'Picnic site', fr: 'Aire de pique-nique', es: 'Área de pícnic' },
    terms: { de: ['picknick', 'rastplatz'], en: ['picnic'], fr: ['pique-nique'], es: ['pícnic'] } },
  { key: 'camp', icon: '🏕️', filter: '["tourism"="camp_site"]',
    label: { de: 'Campingplätze', en: 'Campsites', fr: 'Campings', es: 'Campings' },
    terms: { de: ['camping', 'zelt'], en: ['camping'], fr: ['camping'], es: ['camping', 'acampada'] } },
  { key: 'hotel', icon: '🏨', filter: '["tourism"~"^(hotel|guest_house)$"]',
    label: { de: 'Hotels & Pensionen', en: 'Hotels & guest houses', fr: 'Hôtels & chambres d’hôtes', es: 'Hoteles y pensiones' },
    terms: { de: ['hotel', 'pension', 'unterkunft'], en: ['hotel', 'guesthouse', 'lodging'], fr: ['hôtel', 'hébergement'], es: ['hotel', 'alojamiento'] } },
  { key: 'hostel', icon: '🛏️', filter: '["tourism"="hostel"]',
    label: { de: 'Herbergen', en: 'Hostels', fr: 'Auberges', es: 'Albergues' },
    terms: { de: ['hostel', 'jugendherberge'], en: ['hostel'], fr: ['auberge'], es: ['hostal', 'albergue'] } },
  { key: 'restaurant', icon: '🍴', filter: '["amenity"="restaurant"]',
    label: { de: 'Restaurants', en: 'Restaurants', fr: 'Restaurants', es: 'Restaurantes' },
    terms: { de: ['essen', 'gaststätte'], en: ['food', 'dining'], fr: ['manger'], es: ['comida'] } },
  { key: 'cafe', icon: '☕', filter: '["amenity"="cafe"]',
    label: { de: 'Cafés', en: 'Cafés', fr: 'Cafés', es: 'Cafeterías' },
    terms: { de: ['kaffee'], en: ['coffee'], fr: ['café'], es: ['café'] } },
  { key: 'bar', icon: '🍺', filter: '["amenity"~"^(bar|pub|biergarten)$"]',
    label: { de: 'Bars & Kneipen', en: 'Bars & pubs', fr: 'Bars', es: 'Bares' },
    terms: { de: ['kneipe', 'bier', 'pub'], en: ['pub', 'beer'], fr: ['pub', 'bière'], es: ['bar', 'cerveza'] } },
  { key: 'fast_food', icon: '🍔', filter: '["amenity"="fast_food"]',
    label: { de: 'Imbisse', en: 'Fast food', fr: 'Restauration rapide', es: 'Comida rápida' },
    terms: { de: ['imbiss', 'fastfood'], en: ['takeaway'], fr: ['snack'], es: ['comida rápida'] } },
  { key: 'bakery', icon: '🥖', filter: '["shop"="bakery"]',
    label: { de: 'Bäckereien', en: 'Bakeries', fr: 'Boulangeries', es: 'Panaderías' },
    terms: { de: ['bäcker', 'brot'], en: ['bread'], fr: ['pain'], es: ['pan'] } },
  { key: 'supermarket', icon: '🛒', filter: '["shop"~"^(supermarket|convenience)$"]',
    label: { de: 'Supermärkte', en: 'Supermarkets', fr: 'Supermarchés', es: 'Supermercados' },
    terms: { de: ['laden', 'einkaufen', 'lebensmittel'], en: ['grocery', 'shop'], fr: ['épicerie', 'courses'], es: ['tienda', 'comestibles'] } },
  { key: 'drinking_water', icon: '🚰', filter: '["amenity"="drinking_water"]',
    label: { de: 'Trinkwasser', en: 'Drinking water', fr: 'Eau potable', es: 'Agua potable' },
    one: { de: 'Trinkwasser', en: 'Drinking water', fr: 'Eau potable', es: 'Agua potable' },
    terms: { de: ['wasser', 'brunnen'], en: ['water', 'fountain'], fr: ['eau', 'fontaine'], es: ['agua', 'fuente'] } },
  { key: 'toilets', icon: '🚻', filter: '["amenity"="toilets"]',
    label: { de: 'Toiletten', en: 'Toilets', fr: 'Toilettes', es: 'Aseos' },
    one: { de: 'Toilette', en: 'Toilets', fr: 'Toilettes', es: 'Aseo' },
    terms: { de: ['klo', 'wc'], en: ['restroom', 'wc'], fr: ['wc'], es: ['baño', 'wc'] } },
  { key: 'bench', icon: '🪑', filter: '["amenity"="bench"]',
    label: { de: 'Sitzbänke', en: 'Benches', fr: 'Bancs', es: 'Bancos' },
    one: { de: 'Sitzbank', en: 'Bench', fr: 'Banc', es: 'Banco' },
    terms: { de: ['bank', 'sitzen'], en: ['seat'], fr: ['banc'], es: ['asiento'] } },
  { key: 'shelter', icon: '⛺', filter: '["amenity"="shelter"]',
    label: { de: 'Schutzhütten', en: 'Shelters', fr: 'Abris', es: 'Refugios' },
    one: { de: 'Schutzhütte', en: 'Shelter', fr: 'Abri', es: 'Refugio' },
    terms: { de: ['hütte', 'unterstand', 'schutz'], en: ['hut', 'refuge'], fr: ['refuge', 'abri'], es: ['refugio', 'cabaña'] } },
  { key: 'defibrillator', icon: '🫀', filter: '["emergency"="defibrillator"]',
    label: { de: 'Defibrillatoren', en: 'Defibrillators', fr: 'Défibrillateurs', es: 'Desfibriladores' },
    one: { de: 'Defibrillator', en: 'Defibrillator', fr: 'Défibrillateur', es: 'Desfibrilador' },
    terms: { de: ['defi', 'aed'], en: ['aed'], fr: ['dae', 'défib'], es: ['dea', 'desa'] } },
  { key: 'pharmacy', icon: '💊', filter: '["amenity"="pharmacy"]',
    label: { de: 'Apotheken', en: 'Pharmacies', fr: 'Pharmacies', es: 'Farmacias' },
    terms: { de: ['medikamente'], en: ['chemist', 'drugstore'], fr: [], es: [] } },
  { key: 'hospital', icon: '🏥', filter: '["amenity"~"^(hospital|clinic)$"]',
    label: { de: 'Kliniken', en: 'Hospitals', fr: 'Hôpitaux', es: 'Hospitales' },
    terms: { de: ['krankenhaus', 'klinik'], en: ['hospital', 'clinic'], fr: ['hôpital', 'clinique'], es: ['clínica'] } },
  { key: 'bicycle_repair', icon: '🔧', filter: '["amenity"="bicycle_repair_station"]',
    label: { de: 'Fahrrad-Reparatur', en: 'Bicycle repair', fr: 'Réparation vélo', es: 'Reparación de bicis' },
    one: { de: 'Fahrrad-Reparatur', en: 'Bicycle repair', fr: 'Réparation vélo', es: 'Reparación de bicis' },
    terms: { de: ['fahrrad', 'rad', 'pumpe'], en: ['bike', 'repair', 'pump'], fr: ['vélo', 'pompe'], es: ['bici', 'bomba'] } },
  { key: 'charging', icon: '🔌', filter: '["amenity"="charging_station"]',
    label: { de: 'Ladestationen', en: 'Charging stations', fr: 'Bornes de recharge', es: 'Puntos de carga' },
    one: { de: 'Ladestation', en: 'Charging station', fr: 'Borne de recharge', es: 'Punto de carga' },
    terms: { de: ['laden', 'e-auto', 'strom'], en: ['ev', 'charger'], fr: ['recharge', 'borne'], es: ['carga', 'recarga'] } },
  { key: 'fuel', icon: '⛽', filter: '["amenity"="fuel"]',
    label: { de: 'Tankstellen', en: 'Fuel stations', fr: 'Stations-service', es: 'Gasolineras' },
    one: { de: 'Tankstelle', en: 'Fuel station', fr: 'Station-service', es: 'Gasolinera' },
    terms: { de: ['tanken', 'benzin'], en: ['gas', 'petrol'], fr: ['essence', 'carburant'], es: ['gasolina', 'combustible'] } },
  { key: 'parking', icon: '🅿️', filter: '["amenity"="parking"]',
    label: { de: 'Parkplätze', en: 'Parking', fr: 'Parkings', es: 'Aparcamientos' },
    one: { de: 'Parkplatz', en: 'Parking', fr: 'Parking', es: 'Aparcamiento' },
    terms: { de: ['parken'], en: ['car park'], fr: ['stationnement'], es: ['parking', 'estacionamiento'] } },
  { key: 'place_of_worship', icon: '⛪', filter: '["amenity"="place_of_worship"]',
    label: { de: 'Kirchen & Kultstätten', en: 'Places of worship', fr: 'Lieux de culte', es: 'Lugares de culto' },
    terms: { de: ['kirche', 'kapelle', 'moschee', 'tempel'], en: ['church', 'mosque', 'temple'], fr: ['église', 'chapelle'], es: ['iglesia', 'capilla'] } },
  { key: 'castle', icon: '🏰', filter: '["historic"~"^(castle|fort)$"]',
    label: { de: 'Burgen & Schlösser', en: 'Castles', fr: 'Châteaux', es: 'Castillos' },
    terms: { de: ['burg', 'schloss', 'festung'], en: ['fort', 'palace'], fr: ['château', 'fort'], es: ['castillo', 'fortaleza'] } },
  { key: 'memorial', icon: '🗿', filter: '["historic"~"^(memorial|monument)$"]',
    label: { de: 'Denkmäler', en: 'Memorials', fr: 'Monuments', es: 'Monumentos' },
    one: { de: 'Denkmal', en: 'Memorial', fr: 'Monument', es: 'Monumento' },
    terms: { de: ['denkmal', 'monument', 'gedenk'], en: ['monument'], fr: ['mémorial', 'monument'], es: ['memorial', 'monumento'] } },
  { key: 'ruins', icon: '🏚️', filter: '["historic"="ruins"]',
    label: { de: 'Ruinen', en: 'Ruins', fr: 'Ruines', es: 'Ruinas' },
    terms: { de: [], en: [], fr: [], es: [] } },
  { key: 'peak', icon: '⛰️', filter: '["natural"="peak"]',
    label: { de: 'Gipfel', en: 'Peaks', fr: 'Sommets', es: 'Cumbres' },
    one: { de: 'Gipfel', en: 'Peak', fr: 'Sommet', es: 'Cumbre' },
    terms: { de: ['berg', 'gipfel'], en: ['mountain', 'summit'], fr: ['sommet', 'montagne'], es: ['pico', 'cima', 'montaña'] } },
  { key: 'waterfall', icon: '💧', filter: '["waterway"="waterfall"]',
    label: { de: 'Wasserfälle', en: 'Waterfalls', fr: 'Cascades', es: 'Cascadas' },
    one: { de: 'Wasserfall', en: 'Waterfall', fr: 'Cascade', es: 'Cascada' },
    terms: { de: ['wasserfall'], en: ['waterfall'], fr: ['cascade', 'chute'], es: ['cascada', 'catarata'] } },
  { key: 'park', icon: '🌳', filter: '["leisure"~"^(park|garden)$"]',
    label: { de: 'Parks & Gärten', en: 'Parks & gardens', fr: 'Parcs & jardins', es: 'Parques y jardines' },
    one: { de: 'Park/Garten', en: 'Park/garden', fr: 'Parc/jardin', es: 'Parque/jardín' },
    terms: { de: ['park', 'garten', 'grünanlage'], en: ['park', 'garden'], fr: ['parc', 'jardin'], es: ['parque', 'jardín'] } },
  { key: 'parcel_locker', icon: '📦', filter: '["amenity"="parcel_locker"]',
    label: { de: 'Paketstationen', en: 'Parcel lockers', fr: 'Consignes à colis', es: 'Taquillas de paquetería' },
    one: { de: 'Paketstation', en: 'Parcel locker', fr: 'Consigne à colis', es: 'Taquilla de paquetería' },
    terms: { de: ['paketstation', 'packstation', 'paketbox', 'dhl'], en: ['parcel', 'locker'], fr: ['colis', 'consigne'], es: ['paquetería', 'taquilla'] } },
  { key: 'atm', icon: '🏧', filter: '["amenity"="atm"]',
    label: { de: 'Geldautomaten', en: 'ATMs', fr: 'Distributeurs (DAB)', es: 'Cajeros' },
    one: { de: 'Geldautomat', en: 'ATM', fr: 'Distributeur (DAB)', es: 'Cajero' },
    terms: { de: ['geldautomat', 'bankomat', 'geld', 'bargeld'], en: ['atm', 'cash'], fr: ['dab', 'distributeur', 'retrait'], es: ['cajero', 'efectivo'] } },
  { key: 'post_box', icon: '📮', filter: '["amenity"="post_box"]',
    label: { de: 'Briefkästen', en: 'Post boxes', fr: 'Boîtes aux lettres', es: 'Buzones' },
    one: { de: 'Briefkasten', en: 'Post box', fr: 'Boîte aux lettres', es: 'Buzón' },
    terms: { de: ['briefkasten', 'postkasten', 'post'], en: ['postbox', 'mailbox'], fr: ['boîte aux lettres', 'poste'], es: ['buzón', 'correo'] } },
  { key: 'recycling', icon: '♻️', filter: '["amenity"="recycling"]',
    label: { de: 'Recycling/Container', en: 'Recycling', fr: 'Recyclage', es: 'Reciclaje' },
    one: { de: 'Recycling-Container', en: 'Recycling point', fr: 'Point de recyclage', es: 'Punto de reciclaje' },
    terms: { de: ['recycling', 'container', 'altglas', 'wertstoff', 'altkleider'], en: ['recycling'], fr: ['recyclage', 'tri', 'verre'], es: ['reciclaje', 'contenedor', 'vidrio'] } },
  { key: 'waste_basket', icon: '🗑️', filter: '["amenity"="waste_basket"]',
    label: { de: 'Mülleimer', en: 'Waste baskets', fr: 'Poubelles', es: 'Papeleras' },
    one: { de: 'Mülleimer', en: 'Waste basket', fr: 'Poubelle', es: 'Papelera' },
    terms: { de: ['mülleimer', 'abfall', 'papierkorb', 'müll'], en: ['bin', 'trash', 'litter', 'waste'], fr: ['poubelle', 'déchets'], es: ['papelera', 'basura'] } },
  { key: 'vending_machine', icon: '🥤', filter: '["amenity"="vending_machine"]',
    label: { de: 'Verkaufsautomaten', en: 'Vending machines', fr: 'Distributeurs automatiques', es: 'Máquinas expendedoras' },
    one: { de: 'Verkaufsautomat', en: 'Vending machine', fr: 'Distributeur automatique', es: 'Máquina expendedora' },
    terms: { de: ['automat', 'verkaufsautomat', 'snackautomat'], en: ['vending', 'machine'], fr: ['distributeur', 'automate'], es: ['expendedora', 'máquina', 'vending'] } },
  { key: 'playground', icon: '🛝', filter: '["leisure"="playground"]',
    label: { de: 'Spielplätze', en: 'Playgrounds', fr: 'Aires de jeux', es: 'Parques infantiles' },
    one: { de: 'Spielplatz', en: 'Playground', fr: 'Aire de jeux', es: 'Parque infantil' },
    terms: { de: ['spielplatz', 'kinder'], en: ['playground'], fr: ['jeux'], es: ['juegos', 'infantil'] } },
];

// Label/Icon in der aktuellen UI-Sprache (Fallback Deutsch).
export function presetLabel(p, lang = getLang()) {
  return (p.label && (p.label[lang] || p.label.de)) || p.key;
}

// Singular-Anzeigename (für unbenannte Einzeltreffer, z. B. „Defibrillator"
// statt „Defibrillatoren"). Fehlt `one`, dient das (plurale) Label als Rückfall.
export function presetLabelOne(p, lang = getLang()) {
  return (p.one && (p.one[lang] || p.one.de)) || presetLabel(p, lang);
}

// Fuzzy-Match für die Suchfeld-Erkennung (Paket A2): Treffer, wenn die Eingabe
// im Label ODER einem Alias (irgendeiner Sprache) vorkommt. Nach Relevanz grob
// sortiert (Label-Treffer vor Alias-Treffern). Eingabe ab 2 Zeichen.
export function matchPresets(query, lang = getLang(), limit = 6) {
  const q = (query || '').trim().toLowerCase();
  if (q.length < 2) return [];
  const scored = [];
  for (const p of OVERPASS_PRESETS) {
    const label = presetLabel(p, lang).toLowerCase();
    const allTerms = Object.values(p.terms || {}).flat().map(s => s.toLowerCase());
    let score = -1;
    if (label.startsWith(q)) score = 0;
    else if (label.includes(q)) score = 1;
    else if (allTerms.some(t => t.startsWith(q))) score = 2;
    else if (allTerms.some(t => t.includes(q))) score = 3;
    if (score >= 0) scored.push({ p, score });
  }
  return scored.sort((a, b) => a.score - b.score).slice(0, limit).map(s => s.p);
}
