// Nutzer-Einstellungen mit localStorage-Persistenz

const DEFAULTS = {
  lang: 'de',           // 'de' | 'en'
  lineMode: 'straight', // 'route' | 'straight' | 'none' — Standard: Luftlinie (keine Routing-Anfragen, bis der Nutzer „Route" wählt → schont Engine/Kontingent)
  profile: 'car',       // 'car' | 'bike' | 'foot'
  imgQuality: 'medium', // 'small' | 'medium' | 'large' | 'original'
  sidebar: '',          // '' = automatisch (Desktop offen, mobil zu), 'open' | 'closed'
  albumConfirm: 'on',   // 'on' | 'off' — Bestätigung nach „Foto ins Album gespeichert" (nur native App)
  dcimExifInfo: 'on',   // 'on' | 'off' — einmaliger EXIF-Hinweis beim ersten Album-Speichern (nur native App; im Dashboard umschaltbar)
  imgDownload: 'off',   // 'on' | 'off' — Download-Button für Einzelbilder in der Lightbox (auch beim Teilen/Export)
  webdavUrl: '',        // WebDAV-Ordner-URL (z. B. Nextcloud)
  webdavUser: '',
  webdavPass: ''        // Hinweis: liegt im localStorage — App-Passwort verwenden
};

export function getSetting(key) {
  try {
    return localStorage.getItem('tl-' + key) ?? DEFAULTS[key];
  } catch {
    return DEFAULTS[key]; // localStorage kann in Private-Modes fehlen
  }
}

export function setSetting(key, value) {
  try {
    localStorage.setItem('tl-' + key, value);
  } catch { /* best effort */ }
}
