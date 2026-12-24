// Présentation du formateur : node deck.js <dossier de sortie> (appelé par build.sh).
const pptxgen = require('pptxgenjs')
const React = require('react')
const { renderToStaticMarkup } = require('react-dom/server')
const sharp = require('sharp')
const path = require('path')
const fs = require('fs')
const lu = require('react-icons/lu')
const { applyTheme } = require('./theme.js')

const OUT = path.join(process.argv[2] || path.join(__dirname, 'out'), 'Aviator - Présentation de la formation.pptx')
const SUPPORTS = path.join(__dirname, '..', '..', 'docs', 'formation', 'supports')
const SHOT = n => path.join(SUPPORTS, 'captures', n + '.png')
const LOGO = path.join(SUPPORTS, 'logo.png')

const THEME = {
  name: 'Aviator',
  headFontFace: 'Calibri', bodyFontFace: 'Calibri',
  colors: {
    dk1: '1A2733', lt1: 'FFFFFF', dk2: '12304F', lt2: 'F3F5F6',
    accent1: '0B7A84', accent2: 'C68A70', accent3: '157F4A', accent4: 'B45309', accent5: 'C2261F', accent6: '6D3FC0',
    hlink: '0B7A84', folHlink: '075F67',
  },
}
const HEX = { marine: '12304F', marine9: '0C2238', lagon: '0B7A84', cuivre: 'C68A70', ink: '1A2733', muted: '56636E', line: 'DDE3E6', bg: 'F3F5F6', lagon50: 'E6F4F5', danger50: 'FDECEC', danger: 'C2261F', warn50: 'FEF3E2', warn: 'B45309', ok50: 'E8F6EE', ok: '157F4A', navInk: 'D5E1EC', cuivre50: 'F4E9E3' }

async function icon(name, color = '#FFFFFF') {
  const svg = renderToStaticMarkup(React.createElement(lu[name], { color, size: 256, strokeWidth: 1.8 }))
  const buf = await sharp(Buffer.from(svg)).resize(256, 256).png().toBuffer()
  return 'image/png;base64,' + buf.toString('base64')
}

;(async () => {
  const pres = new pptxgen()
  pres.layout = 'LAYOUT_WIDE' // 13,33 x 7,5
  pres.title = 'Formation Aviator'
  pres.author = 'Aviator'
  pres.company = 'Aviator'
  pres.theme = { headFontFace: THEME.headFontFace, bodyFontFace: THEME.bodyFontFace }
  const C = pres.SchemeColor
  const W = 13.333

  // ---------- Dispositions ----------
  pres.defineSlideMaster({
    title: 'TITRE', background: { color: HEX.marine9 },
    objects: [
      { placeholder: { options: { name: 'title', type: 'title', x: 0.8, y: 3.0, w: 6.8, h: 1.6, fontSize: 44, bold: true, color: C.background1, valign: 'bottom', align: 'left', margin: 0 }, text: '' } },
      { placeholder: { options: { name: 'body', type: 'body', x: 0.8, y: 4.75, w: 6.8, h: 1.2, fontSize: 20, color: HEX.navInk, valign: 'top', margin: 0 }, text: '' } },
    ],
  })
  pres.defineSlideMaster({
    title: 'SECTION', background: { color: HEX.marine },
    objects: [
      { placeholder: { options: { name: 'title', type: 'title', x: 0.8, y: 2.9, w: 9, h: 1.2, fontSize: 40, bold: true, color: C.background1, valign: 'top', align: 'left', margin: 0 }, text: '' } },
      { placeholder: { options: { name: 'body', type: 'body', x: 0.8, y: 4.15, w: 9, h: 1.2, fontSize: 18, color: HEX.navInk, valign: 'top', margin: 0 }, text: '' } },
    ],
    slideNumber: { x: 12.3, y: 6.95, w: 0.6, h: 0.3, fontSize: 10, color: HEX.navInk, align: 'right' },
  })
  pres.defineSlideMaster({
    title: 'CONTENU', background: { color: 'FFFFFF' },
    objects: [
      { placeholder: { options: { name: 'title', type: 'title', x: 0.6, y: 0.4, w: 12.1, h: 0.8, fontSize: 30, bold: true, color: C.text2, valign: 'middle', align: 'left', margin: 0 }, text: '' } },
      { text: { text: 'Formation Aviator · données fictives', options: { x: 0.6, y: 6.95, w: 6, h: 0.3, fontSize: 10, color: HEX.muted, margin: 0 } } },
    ],
    slideNumber: { x: 12.3, y: 6.95, w: 0.6, h: 0.3, fontSize: 10, color: HEX.muted, align: 'right' },
  })

  const ICONS = {}
  for (const n of ['LuUserCheck', 'LuCalculator', 'LuShieldAlert', 'LuLock', 'LuStore', 'LuBuilding2', 'LuCrown', 'LuSearch', 'LuCalendarDays', 'LuKey', 'LuClipboardCheck', 'LuCamera', 'LuPenLine', 'LuFileText', 'LuWallet', 'LuBanknote', 'LuHeartPulse', 'LuArrowLeftRight', 'LuWrench', 'LuReceipt', 'LuRefreshCw', 'LuCar', 'LuCircleCheck', 'LuCircleX', 'LuBell', 'LuUsers', 'LuScrollText', 'LuBookUser', 'LuScale', 'LuTriangleAlert', 'LuFileSpreadsheet', 'LuTruck', 'LuMessageSquare', 'LuGraduationCap']) ICONS[n] = await icon(n)

  // ---------- Briques ----------
  const notes = (s, t) => s.addNotes(t)
  const sectionSlide = (sectionTitle, title, sub, note) => {
    pres.addSection({ title: sectionTitle })
    const s = pres.addSlide({ masterName: 'SECTION', sectionTitle })
    s.addText(title, { placeholder: 'title' })
    s.addText(sub, { placeholder: 'body' })
    s.addImage({ path: LOGO, x: 10.2, y: 2.75, w: 2.4, h: 2.4 * 342 / 716, objectName: 'Logo' })
    notes(s, note)
    return s
  }
  let currentSection = ''
  const content = (title, note) => {
    const s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: currentSection })
    s.addText(title, { placeholder: 'title' })
    notes(s, note)
    return s
  }
  const circleIcon = (s, name, x, y, d, fill) => {
    s.addShape(pres.shapes.OVAL, { x, y, w: d, h: d, fill: { color: fill }, line: { color: fill }, objectName: 'Pastille ' + name })
    const p = d * 0.25
    s.addImage({ data: ICONS[name], x: x + p, y: y + p, w: d - 2 * p, h: d - 2 * p, objectName: 'Icône ' + name })
  }
  const shot = (s, name, x, y, w, alt) => {
    const h = w * 900 / 1440
    s.addShape(pres.shapes.RECTANGLE, { x: x + 0.06, y: y + 0.08, w, h, fill: { color: 'DDE3E6' }, line: { color: 'DDE3E6' }, objectName: 'Ombre capture' })
    s.addImage({ path: SHOT(name), x, y, w, h, altText: alt, objectName: 'Capture ' + name })
    return h
  }
  const bullets = (s, items, x, y, w, h, size = 16) => {
    s.addText(items.map((t, i) => {
      const parts = Array.isArray(t) ? t : [{ text: t }]
      return parts.map((p, k) => ({ text: p.text, options: { bold: !!p.bold, color: p.color, bullet: k === 0 ? { indent: 18 } : undefined, breakLine: k === parts.length - 1 && i < items.length - 1, paraSpaceAfter: 8 } }))
    }).flat(), { x, y, w, h, fontSize: size, color: C.text1, valign: 'top', margin: 0, isTextBox: true })
  }
  const card = (s, x, y, w, h, fill, iconName, iconFill, title, body, size = 14) => {
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x, y, w, h, rectRadius: 0.12, fill: { color: fill }, line: { color: fill }, objectName: 'Carte ' + title })
    if (iconName) circleIcon(s, iconName, x + 0.3, y + 0.3, 0.7, iconFill)
    const tx = x + 0.3, ty = y + (iconName ? 1.15 : 0.3)
    s.addText(title, { x: tx, y: ty, w: w - 0.6, h: 0.45, fontSize: 18, bold: true, color: C.text2, margin: 0, valign: 'top', isTextBox: true })
    const bw = w - 0.6, bh = h - (ty - y) - 0.7
    if (body.startsWith('• ')) bullets(s, body.split('\n').map(l => l.replace(/^• /, '')), tx, ty + 0.55, bw, bh, size)
    else s.addText(body, { x: tx, y: ty + 0.5, w: bw, h: bh, fontSize: size, color: C.text1, margin: 0, valign: 'top', isTextBox: true })
  }
  const callout = (s, x, y, w, h, kind, text) => {
    const map = { warn: [HEX.warn50, HEX.warn, 'LuTriangleAlert'], stop: [HEX.danger50, HEX.danger, 'LuCircleX'], ok: [HEX.ok50, HEX.ok, 'LuCircleCheck'], info: [HEX.lagon50, HEX.lagon, 'LuShieldAlert'] }
    const [fill, col, ic] = map[kind]
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x, y, w, h, rectRadius: 0.1, fill: { color: fill }, line: { color: fill }, objectName: 'Encadré' })
    circleIcon(s, ic, x + 0.2, y + (h - 0.5) / 2, 0.5, col)
    s.addText(text, { x: x + 0.85, y, w: w - 1.0, h, fontSize: 14, color: C.text1, valign: 'middle', margin: 0, isTextBox: true })
  }
  const flow = (s, steps, y, color = HEX.lagon) => {
    const n = steps.length, gap = 0.35, x0 = 0.6, total = 12.1
    const w = (total - gap * (n - 1)) / n
    steps.forEach(([t, d], i) => {
      const x = x0 + i * (w + gap)
      s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x, y, w, h: 2.0, rectRadius: 0.12, fill: { color: i === n - 1 ? HEX.marine : HEX.lagon50 }, line: { color: i === n - 1 ? HEX.marine : HEX.lagon50 }, objectName: 'Étape ' + (i + 1) })
      s.addText(String(i + 1), { x: x + 0.25, y: y + 0.2, w: 0.6, h: 0.5, fontSize: 24, bold: true, color: i === n - 1 ? HEX.cuivre : color, margin: 0, isTextBox: true })
      s.addText(t, { x: x + 0.25, y: y + 0.7, w: w - 0.5, h: 0.45, fontSize: 17, bold: true, color: i === n - 1 ? 'FFFFFF' : HEX.marine, margin: 0, isTextBox: true })
      s.addText(d, { x: x + 0.25, y: y + 1.15, w: w - 0.5, h: 0.8, fontSize: 13, color: i === n - 1 ? HEX.navInk : HEX.ink, margin: 0, valign: 'top', isTextBox: true })
      if (i < n - 1) s.addShape(pres.shapes.ISOSCELES_TRIANGLE, { x: x + w + 0.08, y: y + 0.85, w: 0.2, h: 0.3, rotate: 90, fill: { color: HEX.cuivre }, line: { color: HEX.cuivre }, objectName: 'Flèche' })
    })
  }
  const shotSlide = (title, name, alt, items, note, extra) => {
    const s = content(title, note)
    shot(s, name, 0.6, 1.45, 7.7, alt)
    bullets(s, items, 8.75, 1.5, 4.0, extra ? 3.3 : 4.9)
    if (extra) callout(s, 8.75, 4.95, 4.0, 1.3, extra[0], extra[1])
    return s
  }

  // ---------- Ouverture ----------
  currentSection = 'Ouverture'
  pres.addSection({ title: 'Ouverture' })
  let s = pres.addSlide({ masterName: 'TITRE', sectionTitle: 'Ouverture' })
  s.addImage({ path: LOGO, x: 0.8, y: 0.9, w: 3.2, h: 3.2 * 342 / 716, objectName: 'Logo' })
  s.addText('Formation à l\'application de gestion', { placeholder: 'title' })
  s.addText('Agents des agences · Admin du siège · Direction\nVersion 1.0 · décembre 2026', { placeholder: 'body' })
  s.addImage({ path: SHOT('ag-01-aujourdhui'), x: 7.9, y: 2.2, w: 4.9, h: 4.9 * 900 / 1440, altText: 'Page Aujourd\'hui', objectName: 'Capture accueil' })
  notes(s, 'Accueil des participants. Présentez-vous, rappelez la durée de la formation et le rôle de chacun. Faites signer la feuille de présence (guide du formateur, chapitre « Évaluer et clôturer »).')

  s = content('Le programme', 'Présentez les cinq séances. Les séances 1 et 2 peuvent se tenir le même jour. La séance 5 réunit tout le monde sur les évolutions du parc. Les exercices A13 à A15 se font en autonomie, le lendemain matin.')
  const prog = [
    ['1', 'Démonstration et atelier', 'Agents, siège · 3 h 45', 'LuGraduationCap'],
    ['2', 'Le comptoir', 'Agents · 3 h', 'LuStore'],
    ['3', 'Le siège', 'Admin du siège · 2 h', 'LuBuilding2'],
    ['4', 'La direction', 'Super admin · 1 h 30', 'LuCrown'],
    ['5', 'Les évolutions du parc', 'Tous · 2 h 15', 'LuCar'],
  ]
  prog.forEach(([n, t, d, ic], i) => {
    const x = 0.6 + i * 2.46
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x, y: 1.6, w: 2.2, h: 3.6, rectRadius: 0.12, fill: { color: i === 4 ? HEX.marine : HEX.bg }, line: { color: i === 4 ? HEX.marine : HEX.bg }, objectName: 'Séance ' + n })
    circleIcon(s, ic, x + 0.3, 1.9, 0.8, i === 4 ? HEX.cuivre : HEX.lagon)
    s.addText('Séance ' + n, { x: x + 0.3, y: 2.9, w: 1.7, h: 0.4, fontSize: 13, color: i === 4 ? HEX.navInk : HEX.muted, margin: 0, isTextBox: true })
    s.addText(t, { x: x + 0.3, y: 3.3, w: 1.75, h: 0.9, fontSize: 18, bold: true, color: i === 4 ? 'FFFFFF' : HEX.marine, margin: 0, valign: 'top', isTextBox: true })
    s.addText(d, { x: x + 0.3, y: 4.3, w: 1.75, h: 0.7, fontSize: 13, color: i === 4 ? HEX.navInk : HEX.ink, margin: 0, valign: 'top', isTextBox: true })
  })
  callout(s, 0.6, 5.6, 12.1, 0.9, 'info', 'Le lendemain matin, en autonomie : le retour en retard, sa facture et la retenue sur caution (exercices A13 à A15).')

  s = content('Les règles pour tous', 'Rappelez ces quatre règles au début de chaque séance. Insistez sur la dernière : un comportement surprenant se note, il n\'est pas d\'office une erreur de manipulation.')
  const rules = [
    ['LuUserCheck', 'Votre compte est personnel', 'Chaque action est enregistrée à votre nom. Ne le prêtez pas.'],
    ['LuLock', 'Aucune donnée réelle', 'Pendant la formation : ni vrai client, ni vrai numéro, ni photo de pièce.'],
    ['LuShieldAlert', 'Rien ne sort de l\'entreprise', 'Aucune copie d\'écran envoyée à l\'extérieur.'],
    ['LuMessageSquare', 'On note ce qui surprend', 'Exercice, heure, compte et message affiché : le formateur l\'inscrit au registre.'],
  ]
  rules.forEach(([ic, t, d], i) => {
    const x = 0.6 + (i % 2) * 6.15, y = 1.6 + Math.floor(i / 2) * 2.5
    circleIcon(s, ic, x, y + 0.1, 0.9, HEX.lagon)
    s.addText(t, { x: x + 1.2, y, w: 4.7, h: 0.55, fontSize: 20, bold: true, color: C.text2, margin: 0, isTextBox: true })
    s.addText(d, { x: x + 1.2, y: y + 0.6, w: 4.7, h: 1.2, fontSize: 16, color: C.text1, margin: 0, valign: 'top', isTextBox: true })
  })

  s = content('L\'application calcule, vous vérifiez', 'Message central de la formation. Statuts, prix, taxes, frais, disponibilités : rien ne se saisit à la main. Quand l\'application refuse, le message dit ce qui manque : on le lit, on ne contourne pas.')
  s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: 0.6, y: 1.6, w: 5.9, h: 4.6, rectRadius: 0.14, fill: { color: HEX.marine }, line: { color: HEX.marine }, objectName: 'Bloc calcule' })
  circleIcon(s, 'LuCalculator', 1.0, 2.0, 1.0, HEX.cuivre)
  s.addText('L\'application calcule', { x: 1.0, y: 3.2, w: 5.2, h: 0.6, fontSize: 24, bold: true, color: 'FFFFFF', margin: 0, isTextBox: true })
  s.addText('Le statut des véhicules, la disponibilité, les prix, la TVA et le timbre, les frais de retour, les numéros des factures.', { x: 1.0, y: 3.9, w: 5.1, h: 1.8, fontSize: 17, color: HEX.navInk, margin: 0, valign: 'top', isTextBox: true })
  s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: 6.8, y: 1.6, w: 5.9, h: 4.6, rectRadius: 0.14, fill: { color: HEX.lagon50 }, line: { color: HEX.lagon50 }, objectName: 'Bloc vérifie' })
  circleIcon(s, 'LuCircleCheck', 7.2, 2.0, 1.0, HEX.lagon)
  s.addText('Vous vérifiez', { x: 7.2, y: 3.2, w: 5.2, h: 0.6, fontSize: 24, bold: true, color: HEX.marine, margin: 0, isTextBox: true })
  s.addText('L\'estimation, les lignes de la facture, les frais calculés au retour. Et quand une action est refusée, vous lisez le message : il dit ce qui manque.', { x: 7.2, y: 3.9, w: 5.1, h: 1.8, fontSize: 17, color: HEX.ink, margin: 0, valign: 'top', isTextBox: true })

  s = content('Trois profils, trois périmètres', 'Chaque participant repère son profil. Une entrée absente du menu n\'est pas autorisée ; son adresse tapée à la main répond « Page introuvable », et l\'essai est journalisé.')
  card(s, 0.6, 1.6, 3.9, 4.7, HEX.bg, 'LuStore', HEX.lagon, 'Agent d\'agence', 'Son agence : clients, réservations, départs, retours, factures, encaissements, cautions, caisse, transferts.\n\nLes autres agences en lecture : disponibilités et planning, sans nom de client.')
  card(s, 4.7, 1.6, 3.9, 4.7, HEX.bg, 'LuBuilding2', HEX.lagon, 'Admin du siège', 'Les 4 agences : parc, leasing, maintenance, sinistres, amendes, dépenses, avoirs, exports comptables, paramétrage courant.')
  card(s, 8.8, 1.6, 3.9, 4.7, HEX.cuivre50, 'LuCrown', HEX.cuivre, 'Super admin', 'Tout, dont ce qui lui est réservé : approbations, utilisateurs, journal d\'audit, carnet d\'adresses, paramètres fiscaux et réglages, sauvegardes.')

  // ---------- Se repérer ----------
  currentSection = 'Se repérer'
  sectionSlide('Se repérer', 'Se repérer', 'Connexion, menu et page « Aujourd\'hui »', 'Faites connecter chaque participant avec son compte. L\'admin et le super admin activent leur double authentification. Sur la tablette, installez l\'application avec la commande « Installer » du navigateur.')
  shotSlide('Votre journée commence sur « Aujourd\'hui »', 'ag-01-aujourdhui', 'Page Aujourd\'hui', [
    [{ text: 'Trois boutons : ', bold: true }, { text: 'Encaisser, Nouveau contrat, + Nouvelle réservation' }],
    [{ text: 'Quatre tuiles : ', bold: true }, { text: 'départs, retours, retards, véhicules disponibles' }],
    [{ text: 'Départs et retours du jour, ', bold: true }, { text: 'avec l\'action à faire' }],
    [{ text: 'Mes demandes au super admin ', bold: true }, { text: 'et leur réponse' }],
    [{ text: 'Cautions à restituer, ', bold: true }, { text: 'activité du mois, disponible ailleurs' }],
  ], 'Faites le tour de la page avec un agent. Le bandeau rouge apparaît quand un retour est en retard. Les demandes au super admin passent de « En attente » à « Approuvée » ou « Refusée ».', ['info', 'Un bandeau rouge signale un retour en retard, avec le lien vers le contrat.'])

  // ---------- Le comptoir ----------
  currentSection = 'Le comptoir'
  sectionSlide('Le comptoir', 'Le comptoir', 'Du client à la clôture de la caisse · exercices A1 à A15', 'Fil rouge : la location 1 (rendue en avance, pendant la séance) et la location 2 (rendue en retard, le lendemain).')
  shotSlide('Trouver ou créer un client', 'ag-02-recherche', 'Recherche de clients', [
    'Critère : pièce d\'identité, permis, téléphone ou nom exact',
    'Saisir la valeur complète, puis Rechercher',
    'Absent : + Nouveau client ; un doublon est signalé avant d\'être créé',
    'Vigilance ou liste noire : un bandeau d\'alerte',
  ], 'Exercices A2 et A3. Faites chercher un nom partiel : rien ne sort. C\'est voulu : la recherche est exacte et journalisée, et il n\'y a pas de liste des clients au comptoir.', ['warn', 'La recherche est exacte : « Ben Sal » ne trouve pas « Ben Salah ».'])
  shotSlide('Faire une réservation', 'ag-03-nouvelle-reservation', 'Nouvelle réservation', [
    'Période et agences, catégorie',
    'Un véhicule libre, ou « Sans véhicule précis »',
    'Le client, les options, la remise et son motif',
    'L\'estimation, calculée avec les taxes',
    'Réservation confirmée ou brouillon',
  ], 'Exercices A4 et A5. La remise de 10 DT part en approbation au super admin (seuil à 0 % pendant la formation) : il la décide pendant A6.', ['info', 'Au-delà du seuil, la remise part au super admin : le départ attend sa réponse.'])
  shotSlide('Le planning', 'ag-06-planning', 'Planning', [
    'L\'occupation de chaque véhicule, jour par jour',
    'En haut : les réservations à affecter',
    'Contrats, réservations, interventions, transferts',
    'Les autres agences en « Occupé », sans nom de client',
  ], 'Exercice A5. Montrez la location 2 en attente d\'un véhicule, puis la réservation posée sur le véhicule de la location 1, qui servira à l\'exercice de prolongation refusée (A8).')

  s = content('Le départ, en quatre temps', 'Exercices A6 et A7. Laissez d\'abord un agent essayer de valider sans caution : le refus et son message font partie de l\'apprentissage.')
  flow(s, [
    ['Le contrat', 'Démarrer le contrat, puis Créer le contrat et choisir le véhicule'],
    ['Les conducteurs', 'Vérifier le principal, ajouter les autres (permis, naissance)'],
    ['La caution', 'Recevoir la caution : mode de paiement et montant'],
    ['L\'état des lieux', 'Sur la tablette : relevés, dommages, photos, signature, Valider le départ'],
  ], 1.7)
  callout(s, 0.6, 4.2, 12.1, 1.0, 'ok', 'Départ validé : le contrat passe « En cours » et le véhicule « Loué », sans aucune saisie. Contrat et état des lieux s\'impriment en PDF.')
  callout(s, 0.6, 5.4, 12.1, 1.0, 'info', 'Chaque photo reçoit un angle (avant, arrière, côtés, compteur, intérieur) : la même vue se compare au retour.')

  shotSlide('L\'état des lieux sur la tablette', 'si-25-etat-des-lieux-depart', 'État des lieux de départ', [
    'Kilométrage et carburant',
    'Dommages sur le schéma, ou hors schéma',
    'Photos, chacune avec son angle',
    'Signature du client, au doigt',
    'Valider le départ',
  ], 'Faites manipuler la tablette par chaque agent. Rassurez sur le schéma : un toucher place le dommage, « Dommage hors schéma » couvre les jantes ou l\'intérieur.')

  s = content('Quand le départ est refusé', 'Exercice A6. Le message dit toujours lequel de ces quatre points manque. L\'agent le corrige, ou attend la réponse du super admin dans « Mes demandes au super admin ».')
  const refus = [['LuClipboardCheck', 'État des lieux', 'incomplet'], ['LuCrown', 'Approbation', 'remise ou dérogation pas encore approuvée'], ['LuKey', 'Conducteur', 'âge ou ancienneté du permis insuffisants'], ['LuWallet', 'Caution', 'pas encore reçue']]
  refus.forEach(([ic, t, d], i) => {
    const x = 0.6 + i * 3.08
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x, y: 1.7, w: 2.85, h: 3.3, rectRadius: 0.12, fill: { color: HEX.danger50 }, line: { color: HEX.danger50 }, objectName: 'Refus ' + t })
    circleIcon(s, ic, x + 0.3, 2.0, 0.85, HEX.danger)
    s.addText(t, { x: x + 0.3, y: 3.1, w: 2.3, h: 0.5, fontSize: 20, bold: true, color: HEX.marine, margin: 0, isTextBox: true })
    s.addText(d, { x: x + 0.3, y: 3.65, w: 2.3, h: 1.2, fontSize: 15, color: HEX.ink, margin: 0, valign: 'top', isTextBox: true })
  })
  callout(s, 0.6, 5.4, 12.1, 0.95, 'info', 'Un refus n\'est pas une panne : lisez le message, il dit ce qui manque.')

  shotSlide('Le retour et la restitution', 'ag-09-restitution', 'Page de restitution', [
    'État des lieux de retour, comparé au départ',
    'Contrôle mécanique : bon, à surveiller, à réparer',
    'Frais calculés : kilomètres, carburant, retard, dommages',
    'Clôturer le contrat : il ne se modifie plus',
  ], 'Exercice A10. Un dommage nouveau ouvre un dossier de dommage. Le bouton « Photos départ / retour » met les photos côte à côte, par angle.', ['warn', 'Un contrat clôturé ne se modifie plus : correction par avenant ou facture complémentaire.'])

  s = content('La facture : brouillon, validée, émise', 'Exercice A10. Insistez : la validation est le point de non-retour. Faites essayer de modifier une ligne après validation.')
  flow(s, [
    ['Brouillon', 'Préparé depuis le contrat (Facturer). Lignes libres, justificatifs'],
    ['Validée', 'Numéro attribué, TVA et timbre calculés, client figé. Ne se modifie plus'],
    ['Émise', 'Remise au client : le PDF est figé, avec son empreinte'],
  ], 1.6)
  const corr = [['Brouillon', 'Modifier, ou Abandonner le brouillon'], ['Validée, jamais émise', 'Annuler sans avoir : le numéro est conservé'], ['Émise', 'Un avoir, établi par le siège']]
  s.addText('Corriger une facture', { x: 0.6, y: 3.9, w: 6, h: 0.45, fontSize: 18, bold: true, color: C.text2, margin: 0, isTextBox: true })
  s.addTable([[{ text: 'La facture est…', options: { bold: true, color: 'FFFFFF', fill: { color: HEX.marine } } }, { text: 'Ce que vous faites', options: { bold: true, color: 'FFFFFF', fill: { color: HEX.marine } } }], ...corr.map(([a, b]) => [{ text: a, options: { bold: true } }, b])], { x: 0.6, y: 4.45, w: 12.1, colW: [4, 8.1], fontSize: 15, color: HEX.ink, border: { type: 'solid', pt: 0.75, color: HEX.line }, rowH: 0.48, margin: 0.08 })

  s = content('Encaisser et rendre la caution', 'Exercices A10, A12 et A15. La caution reçue en espèces n\'apparaît pas dans les encaissements du jour : elle est suivie à part, hors chiffre d\'affaires.')
  card(s, 0.6, 1.6, 5.9, 4.7, HEX.bg, 'LuBanknote', HEX.lagon, 'Encaisser', '• Toujours depuis la facture : Encaisser\n• Plusieurs fois, par plusieurs modes\n• Chèque ou virement : référence et banque\n• Un acompte s\'enregistre sur la réservation\n• Les espèces exigent une caisse ouverte\n• Un millime de trop est refusé', 15)
  card(s, 6.8, 1.6, 5.9, 4.7, HEX.bg, 'LuWallet', HEX.lagon, 'Les cautions', '• Opérations → Cautions\n• Restituer : montant vide = tout rendre\n• Demander une retenue : approuvée par le super admin, puis Appliquer la retenue approuvée\n• Restitution possible dans une autre agence\n• Hors chiffre d\'affaires, hors caisse', 15)

  shotSlide('La caisse du jour', 'ag-13-caisse', 'Caisse du jour', [
    [{ text: 'Le matin : ', bold: true }, { text: 'Ouvrir la caisse du jour, avec le fond de caisse' }],
    [{ text: 'La journée : ', bold: true }, { text: 'encaissements du jour, cautions à part' }],
    [{ text: 'Le soir : ', bold: true }, { text: 'compter les espèces, Clôturer la caisse du jour' }],
    'Le journal de caisse retrace la journée',
  ], 'Exercices A1 et A12. Une caisse par agence et par jour. Faites clôturer avec 5 DT d\'écart sans motif, puis avec un motif.', ['stop', 'Un écart sans motif est refusé. Une seconde ouverture le même jour aussi.'])

  // ---------- Le siège ----------
  currentSection = 'Le siège'
  sectionSlide('Le siège', 'Le siège', 'Parc, maintenance, avoirs, exports · exercices S1 à S8', 'Séance de l\'admin du siège. Commencez par le sélecteur d\'agence : « Toutes agences » ou une agence.')
  shotSlide('Le tableau de bord du siège', 'si-01-tableau-de-bord', 'Tableau de bord', [
    'À traiter : exports du mois, loyers de leasing, impayés à relancer',
    'Chiffre d\'affaires HT, marge estimée, taux d\'utilisation',
    'Comparaison des 4 agences, à N-1',
    'Parc, véhicules à revoir, retards et échéances',
  ], 'La marge est une estimation de gestion. La comptabilité reste tenue par l\'expert-comptable, à partir des exports.', ['info', 'La marge est une estimation de gestion, pas un résultat comptable.'])
  shotSlide('Le parc et ses documents', 'si-03-vehicule', 'Fiche véhicule', [
    'Ajouter un véhicule : identification, rattachement, acquisition',
    'Documents et échéances : alerte avant l\'échéance',
    'Relever le kilométrage ; une baisse : Corriger, avec un motif',
    'Le statut change tout seul',
  ], 'Exercice S2. Remplacez l\'assurance par une assurance échue hier : le véhicule passe « Indisponible » sans saisie, et ne peut plus être réservé.', ['stop', 'Assurance ou visite échue : le véhicule devient Indisponible.'])
  shotSlide('Maintenance et sinistres', 'si-09-maintenance', 'Maintenance et sinistres', [
    '+ Nouvelle intervention : le véhicule sort du planning',
    'Les réservations touchées sont signalées',
    'Montant et justificatif : la dépense de l\'intervention',
    'Entretiens préventifs en km ou en date',
  ], 'Exercices S3 et S4. Choisissez une intervention qui chevauche une réservation DEMO pour montrer la réaffectation proposée.')

  s = content('Corriger une facture émise : l\'avoir', 'Exercice S5. Faites d\'abord un avoir supérieur au reste : refusé. Les deux avoirs suivants ont des numéros consécutifs, dans leur propre série.')
  flow(s, [
    ['Créer un avoir', 'Depuis la facture émise : lignes, montants et motif'],
    ['Plafond', 'Jamais plus que le reste de la facture'],
    ['Valider l\'avoir', 'Numéro définitif, série des avoirs, sans trou'],
    ['Émettre', 'Puis rembourser, ou imputer sur une autre facture'],
  ], 1.7)
  callout(s, 0.6, 4.3, 12.1, 1.0, 'info', 'La facture d\'origine n\'est pas modifiée. Seul le siège établit un avoir.')

  shotSlide('Exports et clôture du mois', 'sa-17-exports', 'Exports comptables', [
    [{ text: '1. Contrôles de clôture : ', bold: true }, { text: 'les 12 contrôles du cabinet' }],
    [{ text: '2. Journaux : ', bold: true }, { text: 'ventes, avoirs, encaissements, cautions, dépenses' }],
    [{ text: '3. Clôture : ', bold: true }, { text: 'le mois est figé' }],
    'Rouvrir : super admin seulement, avec un motif',
  ], 'Exercices S6 et S7, en recette seulement. Un contrôle « Bloquant » interdit la clôture ; un « À vérifier » se coche une fois les journaux produits. Le mois en cours ne se clôture pas.', ['stop', 'Le mois en cours ne se clôture pas. Une dépense d\'un mois clôturé est refusée.'])

  // ---------- La direction ----------
  currentSection = 'La direction'
  sectionSlide('La direction', 'La direction', 'Approbations, utilisateurs, audit, réglages · exercices D1 à D8', 'Séance du super admin. Commencez par l\'installation sur le smartphone et la notification d\'essai : les approbations de la séance 2 en dépendent.')
  s = content('Les approbations', 'Exercice D2, en direct pendant la séance des agents. Le refus sans motif est impossible. Le demandeur voit la réponse et reçoit une notification.')
  shot(s, 'sa-01-tableau-de-bord', 0.6, 1.45, 6.6, 'Demandes en attente sur le tableau de bord')
  const appr = [['Remise', 'au-delà du seuil'], ['Dérogation', 'client sur liste noire'], ['Retenue sur caution', 'avec justificatif'], ['Liste noire', 'proposée par une agence'], ['Transfert', 'entre deux agences']]
  appr.forEach(([t, d], i) => {
    const y = 1.5 + i * 0.86
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x: 7.6, y, w: 5.1, h: 0.72, rectRadius: 0.08, fill: { color: 'F1ECFB' }, line: { color: 'F1ECFB' }, objectName: 'Demande ' + t })
    s.addText([{ text: t, options: { bold: true, color: HEX.marine } }, { text: '  ·  ' + d, options: { color: HEX.ink } }], { x: 7.85, y, w: 4.7, h: 0.72, fontSize: 16, valign: 'middle', margin: 0, isTextBox: true })
  })
  callout(s, 7.6, 5.95, 5.1, 0.75, 'stop', 'Refuser exige un motif.')

  s = content('Utilisateurs, audit, carnet d\'adresses', 'Exercices D3 à D5. Un compte désactivé garde son historique. Chaque consultation du carnet et chaque export sont journalisés.')
  card(s, 0.6, 1.6, 3.9, 4.7, HEX.bg, 'LuUsers', HEX.lagon, 'Utilisateurs', 'Créer, désactiver, réactiver, réinitialiser le mot de passe.\n\nAffecter en remplacement dans une autre agence, du … au …\n\nColonne 2FA.')
  card(s, 4.7, 1.6, 3.9, 4.7, HEX.bg, 'LuScrollText', HEX.lagon, 'Journal d\'audit', 'Modifications, connexions, accès refusés, consultations de données clients.\n\nEn lecture seule ; l\'export est lui-même journalisé.')
  card(s, 8.8, 1.6, 3.9, 4.7, HEX.cuivre50, 'LuBookUser', HEX.cuivre, 'Carnet d\'adresses', 'Réservé au super admin, journalisé.\n\nL\'export Excel ne sort pas de l\'entreprise, et jamais de Tunisie.')

  s = content('La règle d\'or de la fiscalité', 'Exercice D7. Ne modifiez aucun réglage fiscal pendant la formation. Montrez seulement où ils se trouvent et le rapport de configuration fiscale.')
  circleIcon(s, 'LuScale', 0.9, 1.9, 1.3, HEX.cuivre)
  s.addText('Taxes, timbre, mentions des factures et numérotation ne changent jamais sans une règle validée par écrit par l\'expert-comptable.', { x: 2.6, y: 1.8, w: 10, h: 1.5, fontSize: 24, bold: true, color: C.text2, margin: 0, valign: 'middle', isTextBox: true })
  shot(s, 'sa-10-rapport-fiscal', 2.6, 3.55, 5.0, 'Rapport de configuration fiscale')
  bullets(s, ['Le rapport de configuration fiscale résume ce qui est en vigueur, pour le cabinet', 'Le format de numérotation avec l\'année reste grisé', 'Chaque modification est journalisée'], 8.1, 3.6, 4.6, 2.8, 15)

  // ---------- Évolutions du parc ----------
  currentSection = 'Évolutions du parc'
  sectionSlide('Évolutions du parc', 'Les évolutions du parc', 'Nouveaux écrans du menu Parc · exercices P1 à P9', 'Séance 5, avec les trois profils. Tous les nouveaux écrans sont dans le menu Parc. Mettez deux agences en binôme pour les transferts.')
  s = content('Six nouveautés, toutes dans le menu Parc', 'Faites ouvrir le menu Parc à chacun. Les agences voient Santé du parc, Transferts et Amendes ; le renouvellement est réservé au siège et à la direction.')
  const nv = [['LuHeartPulse', 'Santé du parc', 'Les véhicules classés par urgence'], ['LuCamera', 'Photos et check-list', 'Photos par angle, contrôle mécanique au retour'], ['LuArrowLeftRight', 'Transferts', 'Un véhicule d\'une agence à l\'autre'], ['LuWrench', 'Sinistres', 'Étapes datées, réparation, bilan'], ['LuReceipt', 'Amendes', 'Le contrat retrouvé d\'après l\'heure'], ['LuRefreshCw', 'Renouvellement', 'Garder ou céder, d\'après les seuils']]
  nv.forEach(([ic, t, d], i) => {
    const x = 0.6 + (i % 3) * 4.1, y = 1.55 + Math.floor(i / 3) * 2.55
    s.addShape(pres.shapes.ROUNDED_RECTANGLE, { x, y, w: 3.85, h: 2.3, rectRadius: 0.12, fill: { color: HEX.bg }, line: { color: HEX.bg }, objectName: 'Nouveauté ' + t })
    circleIcon(s, ic, x + 0.3, y + 0.3, 0.75, HEX.lagon)
    s.addText(t, { x: x + 1.25, y: y + 0.3, w: 2.45, h: 0.75, fontSize: 19, bold: true, color: HEX.marine, margin: 0, valign: 'middle', isTextBox: true })
    s.addText(d, { x: x + 0.3, y: y + 1.25, w: 3.3, h: 0.9, fontSize: 15, color: HEX.ink, margin: 0, valign: 'top', isTextBox: true })
  })

  shotSlide('La santé du parc', 'ag-17-sante', 'Santé du parc', [
    [{ text: '! Action requise : ', bold: true }, { text: 'document échu, entretien dépassé, point à réparer' }],
    [{ text: '▲ À surveiller : ', bold: true }, { text: 'échéance proche, point à surveiller' }],
    [{ text: '● Bon état', bold: true }],
    'Le détail : onglet Santé de la fiche du véhicule',
  ], 'Exercice P1. Dans les données de démonstration, le véhicule DEMO-…-90 (assurance échue) est en « Action requise », le DEMO-…-91 en « À surveiller ».', ['info', 'À consulter chaque matin, avant les départs.'])

  s = content('Photos par angle et check-list au retour', 'Exercice P2. La check-list mécanique est facultative : le retour se valide sans elle. Mais elle alimente la carte « État mécanique » de la santé du véhicule, lue par le siège.')
  card(s, 0.6, 1.6, 5.9, 4.7, HEX.bg, 'LuCamera', HEX.lagon, 'Photos départ / retour', '• Chaque photo reçoit un angle : avant, arrière, côtés, compteur, intérieur\n• Bouton Photos départ / retour sur le contrat\n• Une carte par angle, départ à gauche, retour à droite\n• « Pas de photo » quand un côté manque', 15)
  card(s, 6.8, 1.6, 5.9, 4.7, HEX.bg, 'LuClipboardCheck', HEX.lagon, 'Contrôle mécanique', '• Au retour seulement\n• Par défaut : pneus, freins, niveaux, voyants\n• ● Bon · ▲ À surveiller · ! À réparer, avec une précision\n• Repris dans la santé du véhicule\n• Liste à confirmer avec les agences', 15)

  s = content('Un transfert entre agences', 'Exercice P3, en binôme. L\'agence A demande, le super admin accorde depuis son smartphone, l\'agence B remet le véhicule, l\'agence A le réceptionne avec plus de 50 km d\'écart pour voir le signalement.')
  flow(s, [
    ['Demander', 'L\'agence qui a besoin : véhicule, date, distance, motif'],
    ['Accorder', 'Le super admin, en approbation'],
    ['Remettre', 'L\'agence de départ : Remettre au convoyeur, relevés, photos'],
    ['Réceptionner', 'L\'agence d\'arrivée : relevés ; le véhicule change d\'agence'],
  ], 1.6)
  callout(s, 0.6, 3.95, 5.95, 1.1, 'stop', 'Sans assurance valide, le véhicule ne part pas. Une réservation sur le trajet l\'empêche aussi.')
  callout(s, 6.75, 3.95, 5.95, 1.1, 'warn', 'Visite technique échue : il part, et la fiche indique « Parti sans visite technique valide ».')
  callout(s, 0.6, 5.25, 12.1, 0.95, 'info', 'Pendant le trajet : « ⇄ Transfert » au planning, non louable. Un écart de plus de 50 km avec la distance prévue est signalé.')

  shotSlide('La fiche d\'un transfert', 'ag-19-transfert', 'Fiche transfert', [
    'Trajet, agences, date souhaitée, distance',
    'Départ et arrivée : kilométrage, carburant, convoyeur',
    'Photos du départ et de l\'arrivée',
    'Écart de kilométrage signalé',
  ], 'Montrez l\'écart de +82 km sur cet exemple : au-delà de la tolérance de 50 km, la fiche le signale. Tant que le véhicule n\'est pas parti, l\'agence demandeuse peut annuler, avec un motif.')

  shotSlide('Sinistres et amendes', 'si-14-amende', 'Fiche amende', [
    [{ text: 'Sinistre : ', bold: true }, { text: 'noter une étape, ouvrir une réparation, bilan' }],
    [{ text: 'Amende : ', bold: true }, { text: 'contrat trouvé, à vérifier ou hors location' }],
    'Décider de la suite, puis noter le paiement',
    'Alertes : relance de l\'assureur, échéance de l\'amende',
  ], 'Exercices P5 et P6 (admin du siège). Une infraction proche d\'un départ ou d\'un retour est « À vérifier » : bouton « Rattacher le contrat ».', ['warn', 'Pas de refacturation de l\'amende au client : clause et fiscalité à valider.'])

  shotSlide('Garder ou céder un véhicule', 'si-06-decision', 'Fiche de décision', [
    'Céder · À examiner · Option à décider · Garder',
    'D\'après les seuils de la direction : âge, kilométrage, marge',
    'Tendance sur 24 mois',
    'Garder un an de plus ou céder maintenant',
  ], 'Exercices P7 à P9. Le prix de revente est saisi par le super admin. Rappelez que ce sont des estimations de gestion, et que la fiscalité de la cession n\'entre pas dans le calcul.', ['info', 'Des estimations de gestion : la décision reste celle de la direction.'])

  // ---------- Clôture ----------
  currentSection = 'Clôture'
  sectionSlide('Clôture', 'Pour finir', 'Les refus à connaître, l\'auto-évaluation et la suite', 'Gardez 15 minutes pour le tour de table et l\'auto-évaluation.')
  s = content('Ce que l\'application refuse, et pourquoi', 'Relisez ce tableau avec le groupe : chaque ligne a été vue en exercice. La bonne réaction est toujours la même : lire le message.')
  const ref = [
    ['Recherche partielle d\'un client', 'La recherche est exacte et journalisée'],
    ['Départ sans caution ou sans état des lieux', 'Les quatre conditions du départ'],
    ['Prolongation sur une période réservée', 'Le véhicule n\'est pas libre'],
    ['Modifier une facture validée', 'Le numéro et les taxes sont figés'],
    ['Clôturer la caisse avec un écart sans motif', 'Le motif est obligatoire'],
    ['Avoir supérieur au reste de la facture', 'L\'avoir est plafonné'],
    ['Transfert sans assurance valide', 'Le véhicule ne peut pas rouler'],
    ['Refuser une demande sans motif', 'Le demandeur doit savoir pourquoi'],
  ]
  s.addTable([[{ text: 'Refusé', options: { bold: true, color: 'FFFFFF', fill: { color: HEX.marine } } }, { text: 'Pourquoi', options: { bold: true, color: 'FFFFFF', fill: { color: HEX.marine } } }], ...ref.map(([a, b]) => [a, b])], { x: 0.6, y: 1.5, w: 12.1, colW: [6.3, 5.8], fontSize: 15, color: HEX.ink, border: { type: 'solid', pt: 0.75, color: HEX.line }, rowH: 0.52, margin: 0.08 })

  s = content('Auto-évaluation et suite', 'Chaque stagiaire coche sa grille (guide du formateur). Un « À revoir » donne lieu à une reprise de l\'exercice avant le cahier de recette. Notez les anomalies au registre, les demandes d\'évolution sur la fiche de recueil.')
  flow(s, [
    ['Auto-évaluation', 'Je sais faire seul, ou À revoir'],
    ['Reprises', 'Les exercices « À revoir », en séance ou en recette'],
    ['Anomalies', 'Au registre : exercice, heure, compte, message'],
    ['Cahier de recette', 'Chacun le déroule avec son compte'],
  ], 1.7)
  callout(s, 0.6, 4.3, 12.1, 1.0, 'info', 'Une question de paramétrage (un prix, un délai, un seuil) va à l\'admin du siège ou au super admin.')

  s = pres.addSlide({ masterName: 'TITRE', sectionTitle: 'Clôture' })
  s.addImage({ path: LOGO, x: 0.8, y: 0.9, w: 3.2, h: 3.2 * 342 / 716, objectName: 'Logo' })
  s.addText('Merci', { placeholder: 'title' })
  s.addText('Questions et échanges\nLes guides de chaque profil restent à votre disposition.', { placeholder: 'body' })
  notes(s, 'Remettez les guides de chaque profil. Rappelez le calendrier de la recette et le contact en cas de problème : l\'admin du siège pour les agents, le responsable technique pour le siège et la direction.')

  await pres.writeFile({ fileName: OUT })
  await applyTheme(OUT, THEME)
  console.log('écrit', OUT)
})().catch(e => { console.error(e); process.exit(1) })
