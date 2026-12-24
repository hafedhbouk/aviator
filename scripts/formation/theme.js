// Écrit les couleurs et le nom du thème Aviator dans la présentation produite par pptxgenjs.
// pptxgenjs fixe les deux polices du thème, mais garde la palette d'Office : sans cette étape,
// les couleurs du schéma (texte, fond, accents) restent le bleu et l'orange d'Office.
const fs = require('fs')
const JSZip = require('jszip')

const SLOTS = ['dk1', 'lt1', 'dk2', 'lt2', 'accent1', 'accent2', 'accent3', 'accent4', 'accent5', 'accent6', 'hlink', 'folHlink']

function escapeXml(text) {
  return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')
}

async function applyTheme(file, theme) {
  for (const slot of SLOTS) {
    if (!/^[0-9A-Fa-f]{6}$/.test(theme.colors[slot] || '')) throw new Error(`Couleur ${slot} invalide : six chiffres hexadécimaux attendus`)
  }
  const zip = await JSZip.loadAsync(fs.readFileSync(file))
  const themes = Object.keys(zip.files).filter(name => /^ppt\/theme\/theme\d+\.xml$/.test(name))
  if (themes.length === 0) throw new Error('Aucun thème dans ' + file)

  const name = escapeXml(theme.name)
  const scheme = `<a:clrScheme name="${name}">` + SLOTS.map(slot => `<a:${slot}><a:srgbClr val="${theme.colors[slot].toUpperCase()}"/></a:${slot}>`).join('') + '</a:clrScheme>'

  for (const part of themes) {
    let xml = await zip.file(part).async('string')
    if (!/<a:clrScheme\b[\s\S]*?<\/a:clrScheme>/.test(xml)) throw new Error('Palette introuvable dans ' + part)
    xml = xml.replace(/<a:clrScheme\b[\s\S]*?<\/a:clrScheme>/, scheme)
    xml = xml.replace(/(<a:theme\b[^>]*\bname=")[^"]*(")/, `$1${name}$2`)
    zip.file(part, xml)
  }
  // Pas d'entrée de dossier dans l'archive : un service en ligne peut refuser d'ouvrir le fichier.
  for (const entry of Object.keys(zip.files)) if (zip.files[entry].dir) delete zip.files[entry]
  fs.writeFileSync(file, await zip.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE' }))
}

module.exports = { applyTheme }
