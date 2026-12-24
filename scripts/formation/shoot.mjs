// Captures d'écran des supports de formation, sur le site local https://aviator.test (base de
// développement, données fictives), jamais sur la recette ni la production.
//
// Usage : node shoot.mjs <identifiants.json> [ag|si|sa] [--force] [--dossier=<dossier>]
//   identifiants.json : { "password": "…", "secret": "…" } (mot de passe et secret de double
//   authentification des comptes de captures de captures.json), gardé HORS du dépôt.
//   Sans --force, une capture déjà présente est conservée. --dossier : écrire ailleurs que dans
//   docs/formation/supports/captures (pour un essai).
// Navigateur : Microsoft Edge installé sur le poste (aucun téléchargement).
import { chromium } from 'playwright-core'
import { createHmac } from 'node:crypto'
import { existsSync, mkdirSync, readFileSync, renameSync } from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import sharp from 'sharp'

const HERE = path.dirname(fileURLToPath(import.meta.url))
const REPO = path.resolve(HERE, '..', '..')
const SITE = 'https://aviator.test'

const args = process.argv.slice(2)
const force = args.includes('--force')
const dirArg = args.find(a => a.startsWith('--dossier='))
const DIR = dirArg ? path.resolve(dirArg.slice('--dossier='.length)) : path.join(REPO, 'docs', 'formation', 'supports', 'captures')
const [credsFile, only] = args.filter(a => !a.startsWith('--'))
if (!credsFile) { console.error('Usage : node shoot.mjs <identifiants.json> [ag|si|sa] [--force] [--dossier=<dossier>]'); process.exit(2) }
if (path.resolve(credsFile).toLowerCase().startsWith(REPO.toLowerCase() + path.sep)) {
  console.error('Le fichier d\'identifiants doit rester hors du dépôt.'); process.exit(2)
}
const creds = JSON.parse(readFileSync(credsFile, 'utf8'))
const manifest = JSON.parse(readFileSync(path.join(HERE, 'captures.json'), 'utf8'))

// Code à six chiffres de la double authentification (RFC 6238 : SHA-1, 30 s).
function totp(secret) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
  let bits = ''
  for (const c of secret.replace(/=+$/, '').toUpperCase()) bits += alphabet.indexOf(c).toString(2).padStart(5, '0')
  const key = Buffer.from(bits.match(/.{8}/g).map(b => parseInt(b, 2)))
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)))
  const h = createHmac('sha1', key).update(counter).digest()
  const o = h[h.length - 1] & 15
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1e6).padStart(6, '0')
}

async function blur(file, boxes) {
  const img = sharp(await sharp(file).toBuffer())
  const layers = []
  for (const [x1, y1, x2, y2] of boxes) {
    const area = { left: x1, top: y1, width: x2 - x1, height: y2 - y1 }
    layers.push({ input: await sharp(file).extract(area).blur(14).toBuffer(), left: x1, top: y1 })
  }
  await img.composite(layers).png().toFile(file + '.tmp')
  renameSync(file + '.tmp', file)
}

async function login(page, email) {
  await page.goto(SITE + '/admin/login')
  await page.locator('input[type=email]').fill(email)
  await page.locator('input[type=password]').fill(creds.password)
  await page.locator('form button[type=submit]').first().click()
  // Le champ du code apparaît sur la même page, après la vérification du mot de passe.
  const code = page.locator('input[autocomplete="one-time-code"]').first()
  const challenged = await code.waitFor({ state: 'visible', timeout: 20000 }).then(() => true, () => false)
  if (challenged) {
    await code.click()
    await page.keyboard.type(totp(creds.secret), { delay: 80 })
  }
  await page.waitForURL(u => !String(u).includes('/login'), { timeout: 30000 })
  await page.waitForLoadState('networkidle')
}

mkdirSync(DIR, { recursive: true })
const browser = await chromium.launch({ channel: 'msedge', headless: true })
const report = {}
try {
  for (const [profile, email] of Object.entries(manifest.accounts)) {
    if (only && only !== profile) continue
    const todo = Object.entries(manifest.pages).filter(([id]) => id.startsWith(profile + '-') && (force || !existsSync(path.join(DIR, id + '.png'))))
    if (todo.length === 0) continue
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, ignoreHTTPSErrors: true, locale: 'fr-FR' })
    const page = await context.newPage()
    await login(page, email)
    for (const [id, url] of todo) {
      const file = path.join(DIR, id + '.png')
      let response
      for (let attempt = 1; attempt <= 3; attempt++) {
        try { response = await page.goto(SITE + url) } catch { response = null }
        if (response && response.status() < 500) break
        await page.waitForTimeout(1500) // erreur 500 passagère du poste : un rechargement suffit
      }
      await page.waitForLoadState('networkidle')
      await page.waitForTimeout(800)
      const status = response ? response.status() : 'injoignable'
      if (status !== 200) { report[id] = status; continue }
      await page.screenshot({ path: file, fullPage: false, timeout: 60000 })
      if (manifest.blur[id]) await blur(file, manifest.blur[id])
      report[id] = 'ok'
    }
    await context.close()
  }
} finally {
  await browser.close()
}
console.log(report)
if (Object.values(report).some(s => s !== 'ok')) process.exit(1)
