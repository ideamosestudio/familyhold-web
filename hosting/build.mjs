import { cp, mkdir, readdir, readFile, writeFile } from 'node:fs/promises';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('..', import.meta.url));
const output = resolve(process.argv[2] ?? join(root, 'build', 'ferozo'));
const source = join(root, 'dist');
const production = 'https://www.familyhold.com.ar/';

await mkdir(output, { recursive: true });
if ((await readdir(output)).length) throw new Error('El directorio de salida debe estar vacío');
await cp(source, output, {
  recursive: true,
  filter: path => path !== join(source, 'vercel.json'),
});
const routes = ['', ...(await readdir(source, { withFileTypes: true }))
  .filter(entry => entry.isDirectory() && entry.name !== 'assets')
  .map(entry => entry.name + '/')];

for (const route of routes) {
  const path = join(output, route, 'index.html');
  const html = await readFile(path, 'utf8');
  if (!html.includes('<base href="/familyhold-web/">')) throw new Error('Base inesperada: ' + route);
  await writeFile(path, html.replace('<base href="/familyhold-web/">', '<base href="/">'));
}

const sitemap = routes.map(route => '  <url><loc>' + production + route + '</loc></url>').join('\n');
await writeFile(join(output, 'sitemap.xml'),
  '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + sitemap + '\n</urlset>\n');
await writeFile(join(output, 'robots.txt'),
  'User-agent: *\nAllow: /\n\nSitemap: ' + production + 'sitemap.xml\n');
await cp(join(root, 'hosting', 'ferozo.htaccess'), join(output, '.htaccess'));
await cp(join(root, 'hosting', 'contact.php'), join(output, 'contacto', 'index.php'));
