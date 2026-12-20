// Compile src.css en maquettes.css avec le Tailwind du projet : node docs/ui/site/maquettes/build.mjs
import { compile } from '@tailwindcss/node';
import { Scanner } from '@tailwindcss/oxide';
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const dir = dirname(fileURLToPath(import.meta.url));
const compiler = await compile(readFileSync(join(dir, 'src.css'), 'utf8'), { base: dir, onDependency() {} });
const scanner = new Scanner({ sources: [{ base: dir, pattern: '*.html', negated: false }] });
writeFileSync(join(dir, 'maquettes.css'), compiler.build(scanner.scan()));
console.log('maquettes.css écrit');
