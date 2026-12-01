<?php
/**
 * Sala de Mando · escena principal (gemelo digital 3D de Querétaro).
 * Fase 1: delegaciones extruidas en 3D con 3 métricas conmutables
 * (demanda ciudadana · inversión en obra · rentabilidad electoral), viajes
 * Qrobici como ríos de luz (deck.gl TripsLayer), intro con vuelo de cámara,
 * órbita automática y pantalla completa. Datos reales vía data.php. Solo lectura.
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';     // guard: require_module('salademando')

$dataUrl   = url('modules/salademando/data.php');
$routesUrl = url('assets/data/transporte_rutas.json');   // red AMEQ (lazy, al prender)
$ktTitle  = 'Sala de Mando';
$ktActive = 'salademando';
$ktFluid  = true;
require __DIR__ . '/../../views/layout/kt_top.php';
?>
<style>
  #sdm-stage{position:relative;width:100%;height:calc(100vh - 150px);min-height:540px;
    border-radius:16px;overflow:hidden;background:#05070f;
    box-shadow:0 30px 80px -30px rgba(0,0,0,.6);isolation:isolate}
  #sdm-stage:fullscreen{border-radius:0;height:100vh}
  #sdm-deck{position:absolute;inset:0;width:100%;height:100%}
  .sdm-ov{position:absolute;z-index:3;color:#eaf0fb;font-family:Montserrat,system-ui,sans-serif}
  .sdm-topl{top:18px;left:20px;pointer-events:none}
  .sdm-eyebrow{font-size:11px;letter-spacing:3px;text-transform:uppercase;color:#7fa8e0;font-weight:600}
  .sdm-title{font-size:26px;font-weight:800;line-height:1.05;margin:2px 0 0;
    text-shadow:0 2px 24px rgba(79,148,224,.5)}
  .sdm-sub{font-size:12.5px;color:#adc2e6;margin-top:3px;max-width:430px}
  .sdm-kpis{position:absolute;top:20px;right:20px;display:flex;gap:10px;z-index:3}
  .sdm-kpi{background:rgba(12,22,46,.62);backdrop-filter:blur(8px);border:1px solid rgba(120,160,230,.22);
    border-radius:12px;padding:9px 13px;text-align:right;min-width:92px}
  .sdm-kpi .n{font-size:20px;font-weight:800;font-variant-numeric:tabular-nums;line-height:1}
  .sdm-kpi .l{font-size:10px;letter-spacing:.5px;text-transform:uppercase;color:#9fb6d8;margin-top:3px}
  .sdm-dock{bottom:18px;left:50%;transform:translateX(-50%);display:flex;align-items:center;gap:8px;
    background:rgba(9,16,33,.7);backdrop-filter:blur(10px);border:1px solid rgba(120,160,230,.22);
    border-radius:14px;padding:8px}
  .sdm-pill{appearance:none;border:1px solid transparent;background:transparent;color:#c6d6f0;
    font:600 13px Montserrat,sans-serif;padding:8px 14px;border-radius:10px;cursor:pointer;
    display:flex;align-items:center;gap:7px;transition:all .18s}
  .sdm-pill:hover{background:rgba(255,255,255,.07)}
  .sdm-pill.on{background:#1f4fb0;color:#fff;box-shadow:0 0 0 1px rgba(140,180,255,.5),0 6px 18px -6px #1f4fb0}
  .sdm-dot{width:8px;height:8px;border-radius:50%}
  .sdm-sep{width:1px;height:26px;background:rgba(140,170,220,.25);margin:0 2px}
  .sdm-ico{appearance:none;border:1px solid rgba(120,160,230,.25);background:rgba(255,255,255,.04);
    color:#cfe0f8;width:38px;height:38px;border-radius:10px;cursor:pointer;display:flex;
    align-items:center;justify-content:center;font-size:17px;transition:all .18s}
  .sdm-ico:hover{background:rgba(255,255,255,.1)}
  .sdm-ico.on{color:#7fd4ff;border-color:rgba(127,212,255,.5)}
  .sdm-legend{position:absolute;left:20px;bottom:20px;background:rgba(9,16,33,.66);backdrop-filter:blur(8px);
    border:1px solid rgba(120,160,230,.2);border-radius:12px;padding:11px 13px;z-index:3;width:210px}
  .sdm-legend .lt{font-size:11px;letter-spacing:.5px;text-transform:uppercase;color:#9fb6d8;font-weight:600}
  .sdm-bar{height:9px;border-radius:5px;margin:8px 0 5px}
  .sdm-scale{display:flex;justify-content:space-between;font-size:11px;color:#aec3e6;font-variant-numeric:tabular-nums}
  .sdm-tip{font:500 12px Montserrat,sans-serif;background:rgba(7,12,24,.92);color:#eaf0fb;
    border:1px solid rgba(120,160,230,.35);border-radius:9px;padding:8px 10px;pointer-events:none}
  .sdm-tip b{color:#7fd4ff}
  .sdm-wifilabel{position:absolute;z-index:5;transform:translate(-50%,-140%);pointer-events:none;
    font:700 12px Montserrat,sans-serif;color:#eafcff;white-space:nowrap;max-width:280px;
    background:rgba(6,18,28,.92);border:1px solid rgba(127,232,223,.55);border-radius:9px;
    padding:7px 11px;box-shadow:0 0 22px -4px rgba(16,210,185,.7);text-shadow:0 0 10px rgba(127,232,223,.5)}
  .sdm-wifilabel .d{display:block;font-weight:500;font-size:10.5px;color:#8fd9d0;margin-top:2px;
    text-transform:uppercase;letter-spacing:.5px}
  .sdm-wifilabel::after{content:"";position:absolute;left:50%;top:100%;transform:translateX(-50%);
    border:6px solid transparent;border-top-color:rgba(127,232,223,.55)}
  .sdm-loading{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;z-index:4;
    color:#9fb6d8;font:600 14px Montserrat,sans-serif;background:#05070f}
  .sdm-spin{width:22px;height:22px;border:2px solid rgba(127,168,224,.25);border-top-color:#7fd4ff;
    border-radius:50%;animation:sdmspin .8s linear infinite;margin-right:10px}
  @keyframes sdmspin{to{transform:rotate(360deg)}}
  @media (max-width:720px){
    .sdm-kpis{display:none}.sdm-title{font-size:20px}
    .sdm-dock{flex-wrap:wrap;max-width:94%;justify-content:center}.sdm-legend{display:none}
  }
</style>

<div id="sdm-stage">
  <canvas id="sdm-deck"></canvas>

  <div class="sdm-ov sdm-topl">
    <div class="sdm-eyebrow">Querétaro Vivo · Sala de Mando</div>
    <h1 class="sdm-title">La ciudad, en relieve y en vivo</h1>
    <div class="sdm-sub">Cada delegación se eleva según la métrica elegida. Las estelas son viajes reales de Qrobici y los puntos cian son el WiFi gratuito de la ciudad. Arrastra para girar e inclinar.</div>
  </div>

  <div class="sdm-kpis" id="sdm-kpis">
    <div class="sdm-kpi"><div class="n" id="k-rep">0</div><div class="l">Reportes</div></div>
    <div class="sdm-kpi"><div class="n" id="k-inv">0</div><div class="l">MDP en obra</div></div>
    <div class="sdm-kpi"><div class="n" id="k-via">0</div><div class="l">Viajes vivos</div></div>
    <div class="sdm-kpi"><div class="n" id="k-wifi" style="color:#7fe8df">0</div><div class="l">WiFi gratuito</div></div>
  </div>

  <div class="sdm-legend" id="sdm-legend">
    <div class="lt" id="lg-title">Demanda ciudadana</div>
    <div class="sdm-bar" id="lg-bar"></div>
    <div class="sdm-scale"><span id="lg-min">0</span><span id="lg-max">—</span></div>
  </div>

  <div class="sdm-ov sdm-dock" id="sdm-dock">
    <button class="sdm-pill on" data-metric="demanda"><span class="sdm-dot" style="background:#e85a47"></span>Demanda</button>
    <button class="sdm-pill" data-metric="inversion"><span class="sdm-dot" style="background:#4f94e0"></span>Inversión</button>
    <button class="sdm-pill" data-metric="rentabilidad"><span class="sdm-dot" style="background:#c850dc"></span>Rentabilidad</button>
    <div class="sdm-sep"></div>
    <button class="sdm-ico on" id="sdm-orbit" title="Órbita automática"><i class="ki-filled ki-arrows-circle"></i></button>
    <button class="sdm-ico on" id="sdm-trips" title="Viajes en vivo"><i class="ki-filled ki-abstract-25"></i></button>
    <button class="sdm-ico on" id="sdm-wifi" title="WiFi gratuito"><i class="ki-filled ki-wifi"></i></button>
    <button class="sdm-ico" id="sdm-routes" title="Rutas de transporte"><i class="ki-filled ki-bus"></i></button>
    <button class="sdm-ico" id="sdm-full" title="Pantalla completa"><i class="ki-filled ki-maximize"></i></button>
  </div>

  <div class="sdm-wifilabel" id="sdm-wifilabel" style="display:none"></div>

  <div class="sdm-loading" id="sdm-loading"><span class="sdm-spin"></span>Construyendo la ciudad…</div>
</div>

<script src="https://unpkg.com/deck.gl@8.9.35/dist.min.js"></script>
<script>
const DATA_URL = <?= json_encode($dataUrl, JSON_UNESCAPED_SLASHES) ?>;
const ROUTES_URL = <?= json_encode($routesUrl, JSON_UNESCAPED_SLASHES) ?>;
const RED3D = {T:[90,170,255],C:[255,180,90],L:[120,230,150],M:[200,130,240],MV:[90,230,230],QV:[255,120,120],
  R:[150,170,200],CH:[255,160,80],AIQ:[180,195,205],UAQ:[90,235,200],TAXI:[255,225,90],OTRA:[160,175,200]};

const METRICS = {
  demanda:      {label:'Demanda ciudadana', prop:'demanda',      fmt:v=>Math.round(v).toLocaleString('es-MX'),            unit:'reportes + DIF', c0:[46,64,120], c1:[232,90,71]},
  inversion:    {label:'Inversión en obra', prop:'inversion',    fmt:v=>'$'+(v>=1e6?(v/1e6).toFixed(0)+' MDP':Math.round(v).toLocaleString('es-MX')), unit:'ejercido', c0:[22,52,96], c1:[79,148,224]},
  rentabilidad: {label:'Rentabilidad electoral', prop:'rentabilidad', fmt:v=>v.toFixed(1)+'%',                            unit:'voto PAN', c0:[52,38,92], c1:[200,80,220]},
};
const MAX_H = 5200, TRIP_Z = 5600, LOOP = 2200, TRAIL = 220, ANIM_SPEED = 7, WIFI_Z = 300, ROUTE_Z = 60;

let DATA = null, maxv = {}, deckgl = null, metric = 'demanda';
let time = 0, orbit = true, showTrips = true, userDrag = false, tripData = [];
let showWifi = true, wifiData = [], clock = 0, pulse = 1, selectedWifi = null;
let showRoutes = false, routes3d = null, routesLoading = false;

const HERO  = {longitude:-100.401, latitude:20.588, zoom:10.25, pitch:52, bearing:-22};
const START = {longitude:-100.401, latitude:20.760, zoom:8.7,  pitch:6,  bearing:-22};
let viewState = {...START};

const lerp = (a,b,t)=>[Math.round(a[0]+(b[0]-a[0])*t),Math.round(a[1]+(b[1]-a[1])*t),Math.round(a[2]+(b[2]-a[2])*t)];
const cssRGB = a=>`rgb(${a[0]},${a[1]},${a[2]})`;

function valOf(f){ return +(f.properties[METRICS[metric].prop]) || 0; }
function tOf(f){ const mx = maxv[metric]||1; return Math.min(1, valOf(f)/mx); }
function fillColor(f){ const m=METRICS[metric]; const c=lerp(m.c0,m.c1,Math.pow(tOf(f),0.65)); return [...c, 150]; }
function lineColor(f){ const m=METRICS[metric]; const c=lerp(m.c0,m.c1,Math.min(1,Math.pow(tOf(f),0.5)+0.25)); return [Math.min(255,c[0]+60),Math.min(255,c[1]+70),Math.min(255,c[2]+80),235]; }
function elevation(f){ return tOf(f)*MAX_H; }

function buildLayers(){
  const layers = [];
  layers.push(new deck.GeoJsonLayer({
    id:'deleg', data:DATA.delegaciones, extruded:true, filled:true, wireframe:true, stroked:true,
    getElevation:elevation, getFillColor:fillColor, getLineColor:lineColor, lineWidthMinPixels:1.4,
    elevationScale:1, opacity:1, pickable:true, autoHighlight:true, highlightColor:[255,255,255,40],
    material:{ambient:0.55,diffuse:0.75,shininess:60,specularColor:[200,220,255]},
    transitions:{getElevation:{duration:900,easing:t=>t*(2-t)}, getFillColor:{duration:700}, getLineColor:{duration:700}},
    updateTriggers:{getElevation:[metric], getFillColor:[metric], getLineColor:[metric]},
  }));
  if (showTrips && tripData.length) layers.push(new deck.TripsLayer({
    id:'trips', data:tripData, getPath:d=>d.path, getTimestamps:d=>d.ts,
    getColor:[110,226,255], opacity:0.85, widthMinPixels:2, jointRounded:true, capRounded:true,
    trailLength:TRAIL, currentTime:time, fadeTrail:true,
  }));
  if (showRoutes && routes3d && routes3d.length) layers.push(new deck.PathLayer({
    id:'rutas', data:routes3d, getPath:d=>d.path, getColor:d=>[...(RED3D[d.red]||RED3D.OTRA),190],
    widthUnits:'pixels', getWidth:1.8, widthMinPixels:1, capRounded:true, jointRounded:true,
    parameters:{depthTest:false}, pickable:true, autoHighlight:true, highlightColor:[255,255,255,230],
  }));
  if (showWifi && wifiData.length){
    const glow = {blend:true, blendFunc:[770,1], depthTest:false};   // aditivo = brillo
    layers.push(new deck.ScatterplotLayer({
      id:'wifi-halo', data:wifiData, getPosition:d=>d.position, radiusUnits:'pixels',
      getRadius:10*pulse, radiusMinPixels:4, radiusMaxPixels:26,
      getFillColor:[16,210,185,50], stroked:false, filled:true, parameters:glow, pickable:true,
    }));
    layers.push(new deck.ScatterplotLayer({
      id:'wifi-core', data:wifiData, getPosition:d=>d.position, radiusUnits:'pixels',
      getRadius:3.2*pulse, radiusMinPixels:1.6, radiusMaxPixels:7,
      getFillColor:[200,255,248,235], stroked:false, filled:true, parameters:glow, pickable:true,
    }));
  }
  return layers;
}

function render(){ if(deckgl) deckgl.setProps({viewState, layers:buildLayers()}); positionWifiLabel(); }

const esc = s => String(s==null?'':s).replace(/[&<>]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]));
function showWifiLabel(o){
  selectedWifi = o;
  const el = document.getElementById('sdm-wifilabel');
  el.innerHTML = esc(o.name) + (o.deleg ? `<span class="d">📶 ${esc(o.deleg)}</span>` : '');
  el.style.display = 'block';
  positionWifiLabel();
}
function hideWifiLabel(){ selectedWifi = null; document.getElementById('sdm-wifilabel').style.display = 'none'; }
function positionWifiLabel(){
  if(!selectedWifi || !deckgl) return;
  const el = document.getElementById('sdm-wifilabel');
  try {
    const vp = deckgl.getViewports && deckgl.getViewports()[0];
    if(!vp){ return; }
    const xy = vp.project([selectedWifi.position[0], selectedWifi.position[1]]);
    el.style.left = xy[0] + 'px';
    el.style.top  = xy[1] + 'px';
  } catch(e){ /* viewport aún no listo */ }
}

function setMetric(m){
  metric = m;
  document.querySelectorAll('.sdm-pill').forEach(b=>b.classList.toggle('on', b.dataset.metric===m));
  const M = METRICS[m];
  document.getElementById('lg-title').textContent = M.label;
  document.getElementById('lg-bar').style.background = `linear-gradient(90deg, ${cssRGB(M.c0)}, ${cssRGB(M.c1)})`;
  document.getElementById('lg-min').textContent = '0';
  document.getElementById('lg-max').textContent = M.fmt(maxv[m]||0);
  render();
}

function countUp(id, target, fmt){
  const el = document.getElementById(id); const t0 = performance.now(), D = 1400;
  function step(now){ const k = Math.min(1,(now-t0)/D); const e = 1-Math.pow(1-k,3);
    el.textContent = fmt(target*e); if(k<1) requestAnimationFrame(step); }
  requestAnimationFrame(step);
}

function introFly(){
  const t0 = performance.now(), D = 2600;
  function step(now){ const k = Math.min(1,(now-t0)/D); const e = k<.5?4*k*k*k:1-Math.pow(-2*k+2,3)/2;
    viewState = {
      longitude: START.longitude+(HERO.longitude-START.longitude)*e,
      latitude:  START.latitude +(HERO.latitude -START.latitude )*e,
      zoom:      START.zoom     +(HERO.zoom     -START.zoom     )*e,
      pitch:     START.pitch    +(HERO.pitch    -START.pitch    )*e,
      bearing:   HERO.bearing,
    };
    render();
    if(k<1) requestAnimationFrame(step);
  }
  requestAnimationFrame(step);
}

function animate(){
  if(showTrips){ time += ANIM_SPEED; if(time>LOOP) time = 0; }
  clock++; pulse = 1 + Math.sin(clock*0.05)*0.18;   // latido suave de las luces WiFi
  if(orbit && !userDrag){ viewState = {...viewState, bearing: viewState.bearing + 0.035}; }
  render();
  requestAnimationFrame(animate);
}

function initDeck(){
  const effects = [];
  if (deck.LightingEffect && deck.AmbientLight && deck.DirectionalLight){
    effects.push(new deck.LightingEffect({
      a: new deck.AmbientLight({color:[180,205,255], intensity:1.1}),
      d1: new deck.DirectionalLight({color:[255,255,255], intensity:1.3, direction:[-1,-3,-1]}),
      d2: new deck.DirectionalLight({color:[120,170,255], intensity:0.8, direction:[2,-1,-1]}),
    }));
  }
  deckgl = new deck.Deck({
    canvas:'sdm-deck', viewState, controller:{dragRotate:true, touchRotate:true, inertia:260},
    parameters:{clearColor:[0.02,0.03,0.06,1]}, effects, layers:[], pickingRadius:9,
    onViewStateChange:({viewState:vs})=>{ viewState = vs; render(); },
    onInteractionStateChange:(s)=>{ if(s.isDragging){ userDrag = true; setOrbit(false); } },
    onClick:(info)=>{
      if(info && info.object && info.layer && info.layer.id && info.layer.id.indexOf('wifi')===0)
        showWifiLabel(info.object);
      else hideWifiLabel();
    },
    getTooltip:({object})=>{
      if(object && object.c){   // ruta de transporte
        return {html:`<div class="sdm-tip"><b>🚌 ${object.c}</b><br>${object.od||''}`+
          `<br><span style="color:#9fb6d8">${object.km?object.km+' km':''} · red ${object.red}</span></div>`,
          style:{background:'transparent', boxShadow:'none'}};
      }
      if(!object || !object.properties) return null;
      const p = object.properties, M = METRICS[metric];
      return {html:`<div class="sdm-tip"><b>${p.nombre}</b><br>${M.label}: ${M.fmt(+p[M.prop]||0)}<br>`+
        `<span style="color:#9fb6d8">${(p.tickets||0).toLocaleString('es-MX')} tickets · ${(p.dif||0).toLocaleString('es-MX')} DIF · ${(p.obras||0)} obras</span></div>`,
        style:{background:'transparent', boxShadow:'none'}};
    },
  });
}

function setOrbit(on){ orbit = on; document.getElementById('sdm-orbit').classList.toggle('on', on); }

fetch(DATA_URL).then(r=>r.json()).then(d=>{
  DATA = d;
  ['demanda','inversion','rentabilidad'].forEach(k=>{
    maxv[k] = Math.max(1, ...d.delegaciones.features.map(f=>+f.properties[METRICS[k].prop]||0));
  });
  tripData = (d.trips||[]).map(path=>{
    const p3 = path.map(pt=>[pt[0], pt[1], TRIP_Z]);
    const dur = LOOP*(0.3+Math.random()*0.25), start = Math.random()*(LOOP*0.7), seg = dur/Math.max(1,p3.length-1);
    return {path:p3, ts:p3.map((_,i)=>start+i*seg)};
  });
  wifiData = (d.wifi||[]).map(w=>({position:[w.p[0], w.p[1], WIFI_Z], name:w.n, deleg:w.d}));
  document.getElementById('sdm-loading').style.display = 'none';
  initDeck();
  setMetric('demanda');
  introFly();
  requestAnimationFrame(animate);
  countUp('k-rep', d.kpis.reportes||0, v=>Math.round(v).toLocaleString('es-MX'));
  countUp('k-inv', (d.kpis.inversion||0)/1e6, v=>Math.round(v).toLocaleString('es-MX'));
  countUp('k-via', d.kpis.viajes||0, v=>Math.round(v).toLocaleString('es-MX'));
  countUp('k-wifi', d.kpis.wifi||0, v=>Math.round(v).toLocaleString('es-MX'));
}).catch(err=>{
  document.getElementById('sdm-loading').innerHTML = 'No se pudieron cargar los datos de la ciudad.';
  console.error('[salademando]', err);
});

document.querySelectorAll('.sdm-pill').forEach(b=>b.addEventListener('click', ()=>setMetric(b.dataset.metric)));
document.getElementById('sdm-orbit').addEventListener('click', ()=>{ userDrag = false; setOrbit(!orbit); });
document.getElementById('sdm-trips').addEventListener('click', ()=>{
  showTrips = !showTrips; document.getElementById('sdm-trips').classList.toggle('on', showTrips); render();
});
document.getElementById('sdm-wifi').addEventListener('click', ()=>{
  showWifi = !showWifi; document.getElementById('sdm-wifi').classList.toggle('on', showWifi);
  if(!showWifi) hideWifiLabel(); render();
});
function loadRoutes3d(){
  if(routes3d || routesLoading){ render(); return; }
  routesLoading = true;
  fetch(ROUTES_URL).then(r=>r.json()).then(j=>{
    routes3d = (j.rutas||[]).map(r=>({ c:r.c, od:r.od, km:r.km, red:r.red,
      path:r.p.map(pt=>[pt[0], pt[1], ROUTE_Z]) }));
    routesLoading = false; render();
  }).catch(err=>{ routesLoading = false; console.error('[salademando] rutas', err); });
}
document.getElementById('sdm-routes').addEventListener('click', ()=>{
  showRoutes = !showRoutes; document.getElementById('sdm-routes').classList.toggle('on', showRoutes);
  if(showRoutes) loadRoutes3d(); else render();
});
document.getElementById('sdm-full').addEventListener('click', ()=>{
  const s = document.getElementById('sdm-stage');
  if(!document.fullscreenElement){ s.requestFullscreen && s.requestFullscreen(); }
  else { document.exitFullscreen && document.exitFullscreen(); }
});
window.addEventListener('resize', ()=>render());
</script>
<?php require __DIR__ . '/../../views/layout/kt_bottom.php'; ?>
