# Resumen en video — Centro de Inteligencia (Ejecutivo)

Proyecto [Remotion](https://remotion.dev) que genera el video del briefing ejecutivo
("Resumen en video" dentro de **Ejecutivo**). Es una pieza editorial de ~26 s, 1920×1080
a 30 fps, con la paleta institucional (navy + QRO) y tipografía Montserrat.

El video **renderizado** NO vive aquí: se comitea como asset estático del portal en
`assets/video/resumen-ejecutivo.mp4` (lo sirve Apache directo; el `.htaccess` no bloquea
`.mp4`). Este directorio es solo la **fuente** para poder regenerarlo cuando cambien los datos.

## Estructura

- `src/Root.tsx` — registra la composición `Briefing` (780 frames, 30 fps, 1920×1080).
- `src/Briefing.tsx` — las 5 escenas (Intro · KPIs · Prioridad · Brecha · Cierre).
- `src/index.ts` — entry de Remotion.

## Datos (snapshot)

El video **no** consulta la BD: los números están embebidos en la constante `DATA`
al inicio de `src/Briefing.tsx`. Es un *snapshot* del corte, no datos en vivo. Para
actualizarlo, edita ese objeto con las cifras del corte nuevo (las mismas que muestra
`modules/ejecutivo/briefing.php`: inversión, obras, reportes, DIF, delegación de mayor
brecha y la de mayor holgura, % sin delegación) y vuelve a renderizar.

```ts
const DATA = {
  fecha: '30 de noviembre de 2026',
  inversionMDP: 1739.8,
  obras: 106, terminadas: 78,
  reportes: 117533, dif: 55751,
  top:     {deleg: 'Felipe Carrillo Puerto', score: 35.1, tickets: 13102, invMDP: 121.6},
  holgada: {deleg: 'Santa Rosa Jáuregui', score: -50.9},
  gapPct: 29.7, gapN: 34876,
};
```

## Previsualizar / renderizar

```bash
cd tools/ejec-video
npm install                       # instala Remotion + React (node_modules NO se comitea)
npm run studio                    # Remotion Studio para previsualizar en el navegador
npm run render                    # renderiza a out/briefing.mp4
```

## Publicar el nuevo corte en el portal

Tras renderizar, copia el MP4 al asset que sirve el portal y regenera el poster
(un frame still reescalado a JPG), luego comitea y despliega:

```bash
cp out/briefing.mp4 ../../assets/video/resumen-ejecutivo.mp4
npx remotion still Briefing out/poster.png --frame=150
sips -Z 1280 -s format jpeg -s formatOptions 72 out/poster.png \
  --out ../../assets/video/resumen-ejecutivo-poster.jpg
```

El `sips` anterior es de macOS; en Linux usa ImageMagick
(`convert out/poster.png -resize 1280x -quality 72 ...poster.jpg`).

> Docker NO renderiza el video en el build: solo copia el MP4 ya comiteado. Si cambiaste
> el corte, el MP4/poster nuevos deben estar comiteados **antes** del deploy.
