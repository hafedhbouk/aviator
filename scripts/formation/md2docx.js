// Convertit un Markdown simple (titres, paragraphes, listes, tableaux, images, encadrés) en .docx.
// Usage : node md2docx.js source.md sortie.docx "Titre" "Sous-titre" "Public"
// Images : chemins relatifs au fichier source ; logo de couverture : docs/formation/supports/logo.png.
// Appelé par build.sh, qui écrit les documents hors du dépôt.
const fs = require('fs')
const path = require('path')
const {
  Document, Packer, Paragraph, TextRun, HeadingLevel, ImageRun, Table, TableRow, TableCell,
  WidthType, BorderStyle, ShadingType, AlignmentType, LevelFormat, PageBreak, Footer, Header,
  PageNumber, TableOfContents, PositionalTab, PositionalTabAlignment, PositionalTabRelativeTo,
  PositionalTabLeader,
} = require('docx')

const [, , src, out, title, subtitle, audience] = process.argv
const BASE = path.dirname(path.resolve(src))
const C = { marine: '12304F', lagon: '0B7A84', cuivre: 'C68A70', ink: '1A2733', muted: '56636E',
  line: 'DDE3E6', soft: 'EEF1F2', lagon50: 'E6F4F5', warn50: 'FEF3E2', warn: 'B45309', danger50: 'FDECEC', danger: 'C2261F' }
const FONT = 'Calibri'
const PAGE_W = 11906, MARGIN = 1134 // A4, marges 2 cm
const CONTENT_W = PAGE_W - 2 * MARGIN

function runs(text, base = {}) {
  // **gras**, *italique*, `code`
  const out = []
  const re = /(\*\*[^*]+\*\*|`[^`]+`|\*[^*]+\*)/g
  let last = 0, m
  while ((m = re.exec(text))) {
    if (m.index > last) out.push(new TextRun({ text: text.slice(last, m.index), ...base }))
    const t = m[0]
    if (t.startsWith('**')) out.push(new TextRun({ text: t.slice(2, -2), bold: true, ...base }))
    else if (t.startsWith('`')) out.push(new TextRun({ text: t.slice(1, -1), font: 'Consolas', size: 19, color: C.marine, ...base }))
    else out.push(new TextRun({ text: t.slice(1, -1), italics: true, ...base }))
    last = m.index + t.length
  }
  if (last < text.length) out.push(new TextRun({ text: text.slice(last), ...base }))
  return out
}

const border = { style: BorderStyle.SINGLE, size: 4, color: C.line }
const borders = { top: border, bottom: border, left: border, right: border }

function table(rows) {
  const header = rows[0]
  const body = rows.slice(2) // ligne 1 = séparateur
  const n = header.length
  // largeurs : proportionnelles à la longueur moyenne du texte, bornées
  const lens = header.map((h, i) => Math.max(h.length, ...body.map(r => (r[i] || '').length)))
  const capped = lens.map(l => Math.min(Math.max(l, 6), 60))
  const sum = capped.reduce((a, b) => a + b, 0)
  let widths = capped.map(l => Math.floor(CONTENT_W * l / sum))
  widths[n - 1] += CONTENT_W - widths.reduce((a, b) => a + b, 0)
  const cell = (text, i, head) => new TableCell({
    borders, width: { size: widths[i], type: WidthType.DXA },
    shading: head ? { fill: C.marine, type: ShadingType.CLEAR, color: 'auto' } : undefined,
    margins: { top: 60, bottom: 60, left: 100, right: 100 },
    children: [new Paragraph({ spacing: { before: 0, after: 0 }, children: runs(text, head ? { bold: true, color: 'FFFFFF', size: 19 } : { size: 19 }) })],
  })
  return new Table({
    width: { size: CONTENT_W, type: WidthType.DXA }, columnWidths: widths,
    rows: [
      new TableRow({ tableHeader: true, children: header.map((h, i) => cell(h, i, true)) }),
      ...body.map((r, ri) => new TableRow({ cantSplit: true, children: header.map((_, i) => {
        const c = cell(r[i] || '', i, false)
        return c
      }) })),
    ],
  })
}

function callout(kind, lines) {
  const map = { info: [C.lagon50, C.lagon, 'À savoir'], warn: [C.warn50, C.warn, 'Attention'], stop: [C.danger50, C.danger, 'Refusé par l\'application'], tip: [C.lagon50, C.lagon, 'Conseil'], anim: ['F4E9E3', '5E3320', 'Pour l\'animateur'], ok: ['E8F6EE', '11663B', 'Résultat attendu'] }
  const [fill, color, label] = map[kind] || map.info
  if (lines.length && kind === 'ok') lines = [lines[0].charAt(0).toUpperCase() + lines[0].slice(1), ...lines.slice(1)]
  const paras = [new Paragraph({ spacing: { before: 0, after: 60 }, children: [new TextRun({ text: label, bold: true, color, size: 20 })] })]
  for (const l of lines) {
    if (/^[-*] /.test(l)) paras.push(new Paragraph({ numbering: { reference: 'bullets', level: 0 }, spacing: { before: 0, after: 40 }, children: runs(l.slice(2), { size: 20 }) }))
    else paras.push(new Paragraph({ spacing: { before: 0, after: 40 }, children: runs(l, { size: 20 }) }))
  }
  return new Table({
    width: { size: CONTENT_W, type: WidthType.DXA }, columnWidths: [CONTENT_W],
    rows: [new TableRow({ cantSplit: true, children: [new TableCell({
      width: { size: CONTENT_W, type: WidthType.DXA },
      borders: { top: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' }, bottom: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' }, right: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' }, left: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' } },
      shading: { fill, type: ShadingType.CLEAR, color: 'auto' },
      margins: { top: 120, bottom: 120, left: 180, right: 180 }, children: paras,
    })] })],
  })
}

function image(file, caption) {
  const p = path.resolve(BASE, file)
  const buf = fs.readFileSync(p)
  const w = buf.readUInt32BE(16), h = buf.readUInt32BE(20) // PNG
  const maxW = 560 // px à 96 dpi ≈ 16,4 cm
  const width = Math.min(maxW, w), height = Math.round(h * width / w)
  const out = [new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 120, after: 40 }, keepNext: true,
    children: [new ImageRun({ type: 'png', data: buf, transformation: { width, height }, altText: { title: caption, description: caption, name: path.basename(file) } })] })]
  if (caption) out.push(new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 0, after: 200 }, children: [new TextRun({ text: caption, italics: true, color: C.muted, size: 18 })] }))
  return out
}

function parse(md) {
  const lines = md.replace(/\r/g, '').split('\n')
  const out = []
  let i = 0
  let numberedInstance = 0
  let chapter = 0
  const nextIsH1 = (k) => { while (k < lines.length && !lines[k].trim()) k++; return k >= lines.length || /^# /.test(lines[k]) }
  while (i < lines.length) {
    let l = lines[i]
    if (!l.trim()) { i++; continue }
    if (l.startsWith('<!--')) { while (i < lines.length && !lines[i].includes('-->')) i++; i++; continue }
    if (l.trim() === '\\pagebreak') { out.push(new Paragraph({ children: [new PageBreak()] })); i++; continue }
    let m
    if ((m = l.match(/^(#{1,4}) (.*)$/))) {
      const lvl = m[1].length
      if (lvl === 1 && !process.env.NO_NUM) { chapter++; m[2] = chapter + '. ' + m[2] }
      const H = [HeadingLevel.HEADING_1, HeadingLevel.HEADING_2, HeadingLevel.HEADING_3, HeadingLevel.HEADING_4][lvl - 1]
      out.push(new Paragraph({ heading: H, pageBreakBefore: lvl === 1 && out.length > 0, children: runs(m[2]) }))
      i++; continue
    }
    if ((m = l.match(/^!\[(.*)\]\((.*)\)$/))) { out.push(...image(m[2], m[1])); i++; continue }
    if ((m = l.match(/^:::(\w+)/))) {
      const kind = m[1]; const body = []; i++
      while (i < lines.length && lines[i].trim() !== ':::') { if (lines[i].trim()) body.push(lines[i].trim()); i++ }
      i++; out.push(callout(kind, body)); if (!nextIsH1(i)) out.push(new Paragraph({ spacing: { before: 0, after: 80 }, children: [] })); continue
    }
    if (l.startsWith('|')) {
      const rows = []
      while (i < lines.length && lines[i].startsWith('|')) {
        rows.push(lines[i].trim().replace(/^\||\|$/g, '').split(/(?<!\\)\|/).map(c => c.trim().replace(/\\\|/g, '|'))); i++
      }
      out.push(table(rows)); if (!nextIsH1(i)) out.push(new Paragraph({ spacing: { before: 0, after: 120 }, children: [] })); continue
    }
    if (/^\s*[-*] /.test(l) || /^\s*\d+\. /.test(l)) {
      numberedInstance++
      while (i < lines.length && (/^\s*[-*] /.test(lines[i]) || /^\s*\d+\. /.test(lines[i]) || (/^\s{2,}\S/.test(lines[i]) && lines[i].trim()))) {
        const li = lines[i]
        const indent = li.match(/^\s*/)[0].length
        const level = Math.min(Math.floor(indent / 2), 2)
        const isNum = /^\s*\d+\. /.test(li)
        const text = li.replace(/^\s*([-*]|\d+\.) /, '')
        if (!/^\s*([-*]|\d+\.) /.test(li)) { // continuation
          out.push(new Paragraph({ indent: { left: 720 * (level) }, spacing: { before: 0, after: 60 }, children: runs(li.trim()) }))
        } else {
          out.push(new Paragraph({ numbering: isNum ? { reference: 'numbers', level, instance: numberedInstance } : { reference: 'bullets', level }, spacing: { before: 0, after: 60 }, children: runs(text) }))
        }
        i++
      }
      out.push(new Paragraph({ spacing: { before: 0, after: 60 }, children: [] }))
      continue
    }
    // paragraphe
    const buf = [l.trim()]; i++
    while (i < lines.length && lines[i].trim() && !/^(#|!\[|\||:::|\s*[-*] |\s*\d+\. |<!--|\\pagebreak)/.test(lines[i])) { buf.push(lines[i].trim()); i++ }
    out.push(new Paragraph({ spacing: { before: 0, after: 140 }, children: runs(buf.join(' ')) }))
  }
  return out
}

const md = fs.readFileSync(src, 'utf8')
const logo = fs.readFileSync(path.join(__dirname, '..', '..', 'docs', 'formation', 'supports', 'logo.png'))

const cover = [
  new Paragraph({ spacing: { before: 1800, after: 400 }, alignment: AlignmentType.CENTER, children: [new ImageRun({ type: 'png', data: logo, transformation: { width: 300, height: Math.round(300 * 342 / 716) }, altText: { title: 'Logo Aviator', description: 'Logo Aviator Rent Car', name: 'logo' } })] }),
  new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 400, after: 200 }, children: [new TextRun({ text: title, bold: true, size: 52, color: C.marine, font: FONT })] }),
  new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 0, after: 600 }, children: [new TextRun({ text: subtitle, size: 28, color: C.lagon, font: FONT })] }),
  new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 0, after: 80 }, children: [new TextRun({ text: audience, size: 22, color: C.muted })] }),
  new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 0, after: 80 }, children: [new TextRun({ text: 'Application de gestion Aviator · version 1.0 · décembre 2026', size: 20, color: C.muted })] }),
  new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 1600, after: 0 }, children: [new TextRun({ text: 'Document interne. Captures prises sur des données fictives.', size: 18, italics: true, color: C.muted })] }),
  new Paragraph({ children: [new PageBreak()] }),
  new Paragraph({ spacing: { before: 0, after: 200 }, children: [new TextRun({ text: 'Sommaire', bold: true, size: 32, color: C.marine })] }),
  new TableOfContents('Sommaire', { hyperlink: true, headingStyleRange: '1-2' }),
]

const doc = new Document({
  creator: 'Aviator', title, description: subtitle,
  features: { updateFields: true },
  styles: {
    default: { document: { run: { font: FONT, size: 21, color: C.ink } } },
    paragraphStyles: [
      { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 34, bold: true, color: C.marine }, paragraph: { spacing: { before: 120, after: 200 }, keepNext: true, outlineLevel: 0 } },
      { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 27, bold: true, color: C.lagon }, paragraph: { spacing: { before: 300, after: 120 }, keepNext: true, outlineLevel: 1 } },
      { id: 'Heading3', name: 'Heading 3', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 23, bold: true, color: C.marine }, paragraph: { spacing: { before: 220, after: 100 }, keepNext: true, outlineLevel: 2 } },
      { id: 'Heading4', name: 'Heading 4', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 21, bold: true, color: C.ink }, paragraph: { spacing: { before: 160, after: 80 }, keepNext: true, outlineLevel: 3 } },
    ],
  },
  numbering: {
    config: [
      { reference: 'bullets', levels: [0, 1, 2].map(level => ({ level, format: LevelFormat.BULLET, text: ['•', '–', '·'][level], alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 360 + 360 * level, hanging: 260 } } } })) },
      { reference: 'numbers', levels: [0, 1, 2].map(level => ({ level, format: level === 1 ? LevelFormat.LOWER_LETTER : LevelFormat.DECIMAL, text: `%${level + 1}.`, alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 360 + 360 * level, hanging: 300 } } } })) },
    ],
  },
  sections: [
    { properties: { page: { size: { width: PAGE_W, height: 16838 }, margin: { top: MARGIN, bottom: MARGIN, left: MARGIN, right: MARGIN } } }, children: cover },
    {
      properties: { page: { size: { width: PAGE_W, height: 16838 }, margin: { top: MARGIN, bottom: MARGIN, left: MARGIN, right: MARGIN } } },
      headers: { default: new Header({ children: [new Paragraph({ border: { bottom: { style: BorderStyle.SINGLE, size: 4, color: C.line, space: 4 } }, children: [new TextRun({ text: 'Aviator', bold: true, color: C.marine, size: 17 }), new TextRun({ text: '  ·  ' + title, color: C.muted, size: 17 })] })] }) },
      footers: { default: new Footer({ children: [new Paragraph({ children: [new TextRun({ text: 'Document interne · données fictives', color: C.muted, size: 16 }), new TextRun({ children: [new PositionalTab({ alignment: PositionalTabAlignment.RIGHT, relativeTo: PositionalTabRelativeTo.MARGIN, leader: PositionalTabLeader.NONE }), 'Page ', PageNumber.CURRENT, ' / ', PageNumber.TOTAL_PAGES], color: C.muted, size: 16 })] })] }) },
      children: parse(md),
    },
  ],
})

Packer.toBuffer(doc).then(b => { fs.writeFileSync(out, b); console.log('écrit', out, b.length, 'octets') })
