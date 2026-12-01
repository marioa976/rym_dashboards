<?php
/**
 * Ejecutivo · Tablero de dirección (Reporte 1).
 * Cruza los indicadores de todos los módulos por delegación y los eleva a
 * inteligencia visual con Apache ECharts:
 *   - KPIs con conteo animado.
 *   - Cuadrante Demanda × Inversión, Brecha de atención, Radar multimétrica,
 *     Treemap de inversión y Obras por estatus.
 *   - Matriz cruzada delegación × módulo con mini-barras y sombreado.
 * La capa de inteligencia (ej_inteligencia) la comparte con briefing.php.
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';     // guard: require_module('ejecutivo')
require_once __DIR__ . '/lib.php';

$nombre = htmlspecialchars((string)(Auth::user()['nombre'] ?? 'usuario'));
$kpis = ['obras'=>['n'=>0,'inv'=>0,'term'=>0],'areas'=>['n'=>0],'dif'=>['n'=>0,'geo'=>0],'zendesk'=>['n'=>0,'geo'=>0],'bloque'=>['n'=>0],'wifi'=>['n'=>0,'geo'=>0]];
$matriz = []; $estatus = []; $qrobici = null; $dbError = null; $intel = ['rows'=>[],'alerts'=>[],'gap'=>[]];
$tmeta = ej_transporte_meta();   // red de transporte (asset, no DB)
$rmeta = ej_recarga_meta();      // puntos de recarga (asset, no DB)
try {
    $pdo = ej_pdo();
    $kpis = ej_kpis($pdo);
    $matriz = ej_matriz($pdo);
    $estatus = ej_obras_estatus($pdo);
    $qrobici = ej_qrobici($pdo);       // remoto, cacheado (puede ser null si no responde)
    $intel = ej_inteligencia($matriz, $kpis, $qrobici);
} catch (Throwable $e) { error_log("[portal] " . $e->getMessage()); $dbError = "No se pudieron cargar los datos."; }

// Inyecta la columna Qrobici (viajes por delegación de estación origen) en la matriz.
foreach ($matriz as $d => &$row) { $row['qrobici'] = $qrobici['por_deleg'][$d] ?? 0; }
unset($row);

function ej_money($v): string { return $v >= 1e6 ? '$'.number_format($v/1e6,1).' MDP' : '$'.number_format((float)$v); }

// Paleta por delegación (consistente en todo el tablero).
$degColor = [
    'Centro Histórico'           => '#005ab2',
    'Epigmenio González'         => '#8e44ad',
    'Felipe Carrillo Puerto'     => '#e0872b',
    'Félix Osores Sotomayor'     => '#c0392b',
    'Josefa Vergara y Hernández' => '#159c9c',
    'Santa Rosa Jáuregui'        => '#2e9e5b',
    'Villa Cayetano Rubio'       => '#d4a017',
];

// columnas de la matriz (clave, etiqueta, color acento)
$cols = [
    ['obras',  'Obras',      '#c85a2b'],
    ['inv',    'Inversión',  '#a8481f'],
    ['areas',  'Áreas v.',   '#2e9e5b'],
    ['dif',    'DIF apoyos', '#8e44ad'],
    ['tickets','Tickets',    '#005ab2'],
    ['bloque', 'Bloque',     '#159c9c'],
    ['qrobici','Qrobici',    '#e0872b'],
    ['wifi',   'WiFi',       '#0ea5a3'],
];
$maxc = []; $tot = [];
foreach ($cols as $c) { $maxc[$c[0]] = 0; $tot[$c[0]] = 0; }
foreach ($matriz as $d => $v) foreach ($cols as $c) { $maxc[$c[0]] = max($maxc[$c[0]], $v[$c[0]]); $tot[$c[0]] += $v[$c[0]]; }

// Payload para ECharts: una fila por delegación con sus métricas + inteligencia.
$deg = ej_delegaciones();
$payload = ['deg'=>[], 'medianas'=>$intel['medianas'] ?? [], 'estatus'=>[], 'gap'=>$intel['gap'] ?? []];
foreach ($intel['rows'] as $r) {
    $payload['deg'][] = [
        'd'=>$r['deleg'], 'color'=>$degColor[$r['deleg']] ?? '#64748b',
        'obras'=>$r['m']['obras'], 'inv'=>round($r['m']['inv']/1e6,2),
        'areas'=>$r['m']['areas'], 'dif'=>$r['m']['dif'], 'tickets'=>$r['m']['tickets'],
        'bloque'=>$r['m']['bloque'], 'qrobici'=>$r['m']['qrobici'],
        'score'=>$r['score'], 'nec'=>$r['necesidad'], 'resp'=>$r['respuesta'], 'norm'=>$r['norm'],
    ];
}
$ESTC = ['TERMINADA'=>'#2e9e5b','EN EJECUCIÓN'=>'#005ab2','EN LICITACIÓN'=>'#e0872b','EN SUSPENSIÓN'=>'#c0392b'];
foreach ($estatus as $e) $payload['estatus'][] = ['name'=>$e['estatus'],'value'=>(int)$e['n'],'itemStyle'=>['color'=>$ESTC[$e['estatus']]??'#94a3b8']];

// top hallazgo (mayor brecha) para la tira de prioridad
$top = $intel['rows'][0] ?? null;
$nAlertas = count($intel['alerts'] ?? []);

$ktTitle  = 'Tablero Ejecutivo';
$ktActive = 'ejecutivo';
require __DIR__ . '/../../views/layout/kt_top.php';
?>
<script src="https://cdn.jsdelivr.net/npm/echarts@5.5.1/dist/echarts.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js"></script>
<style>
  .ej-fade{opacity:0;transform:translateY(14px)}
  .ej-chart{height:320px;width:100%}
  .ej-bar{height:6px;border-radius:3px;background:currentColor;opacity:.85}
  .ej-kpi-val{font-variant-numeric:tabular-nums}
</style>

  <!-- Hero -->
  <div class="ej-fade rounded-xl p-6 mb-5 text-white relative overflow-hidden" style="background:linear-gradient(120deg,#0b1733,#14224a 45%,#1f3d82)">
    <div class="absolute inset-0 opacity-20" style="background:radial-gradient(circle at 85% 20%,#4f86d6,transparent 45%)"></div>
    <div class="relative">
      <div class="flex items-center gap-2 text-xs uppercase tracking-widest opacity-80 mb-1">Inteligencia de gobierno · <?= count($deg) ?> delegaciones</div>
      <h1 class="text-2xl font-bold text-white">Tablero Ejecutivo</h1>
      <p class="text-sm opacity-90 mt-1">Hola, <?= $nombre ?>. Indicadores de todos los módulos cruzados por delegación, con lectura de prioridades.</p>
    </div>
  </div>

  <?php if ($dbError): ?>
    <div class="rounded-lg border border-destructive/30 bg-destructive/10 text-destructive px-4 py-3 mb-5 text-sm">No se pudieron cargar los datos.<br><span class="text-xs opacity-80"><?= htmlspecialchars($dbError) ?></span></div>
  <?php endif; ?>

  <!-- Tira de prioridad + acceso al briefing -->
  <?php if ($top): ?>
  <a href="briefing.php" class="ej-fade block rounded-xl p-4 mb-5 border border-border hover:shadow-md transition-shadow" style="background:linear-gradient(90deg,rgba(192,57,43,.08),transparent)">
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
      <span class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wide px-2 py-1 rounded" style="background:#c0392b;color:#fff">● Prioridad de atención</span>
      <span class="text-sm"><b><?= htmlspecialchars($top['deleg']) ?></b> es hoy la delegación con mayor brecha entre necesidad y respuesta (índice <?= number_format($top['score'],1) ?>).</span>
      <span class="ml-auto text-sm font-semibold" style="color:#005ab2">Abrir Centro de Inteligencia (<?= $nAlertas ?> alertas) →</span>
    </div>
  </a>
  <?php endif; ?>

  <!-- KPI tiles -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-5">
    <?php
    $tiles = [
      ['Obras',        (float)$kpis['obras']['n'], '', ej_money($kpis['obras']['inv']).' · '.$kpis['obras']['term'].' terminadas', '#c85a2b', '../obras/index.php'],
      ['Áreas verdes', (float)$kpis['areas']['n'], '', 'áreas mapeadas', '#2e9e5b', '../areasverdes/index.php'],
      ['DIF · padrón', (float)$kpis['dif']['n'], '', number_format($kpis['dif']['geo']).' geolocalizados', '#8e44ad', '../dif/dashboard.php'],
      ['Zendesk',      (float)$kpis['zendesk']['n'], '', number_format($kpis['zendesk']['geo']).' geolocalizados', '#005ab2', '../zendesk/dashboard.php'],
      ['Bloque',       (float)$kpis['bloque']['n'], '', 'beneficiarios', '#159c9c', '../bloque/index.php'],
      ['Qrobici',      $qrobici ? (float)$qrobici['kpis']['viajes'] : 0, $qrobici?'':'—', $qrobici ? number_format($qrobici['kpis']['estaciones']).' estaciones · '.number_format($qrobici['kpis']['km']).' km' : 'sin conexión remota', '#e0872b', '../qrobici/index.php'],
      ['WiFi gratuito', (float)$kpis['wifi']['n'], '', number_format($kpis['wifi']['geo']).' ubicados en mapa', '#0ea5a3', 'mapa.php'],
      ['Transporte',   (float)$tmeta['n'], '', number_format($tmeta['km']).' km de red', '#18407a', 'mapa.php'],
      ['Puntos recarga', (float)$rmeta['n'], '', 'tarjeta AMEQ', '#d6336c', 'mapa.php'],
    ];
    foreach ($tiles as [$t, $v, $raw, $s, $ac, $href]): ?>
      <a class="ej-fade kt-card hover:shadow-md transition-shadow" href="<?= $href ?>" style="border-inline-start:4px solid <?= $ac ?>">
        <div class="kt-card-content p-4 flex flex-col gap-1">
          <span class="text-xs font-bold uppercase tracking-wide" style="color:<?= $ac ?>"><?= $t ?></span>
          <span class="ej-kpi-val text-2xl font-bold leading-tight" data-count="<?= $v ?>"><?= $raw !== '' ? $raw : '0' ?></span>
          <span class="text-xs text-secondary-foreground"><?= $s ?></span>
        </div>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Gráficas de inteligencia -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-5">
    <div class="ej-fade kt-card lg:col-span-2">
      <div class="kt-card-header flex-col items-start gap-1 py-4">
        <h2 class="kt-card-title">Cuadrante Demanda × Inversión</h2>
        <span class="text-xs text-secondary-foreground font-normal">Eje X = tickets ciudadanos · Eje Y = inversión en obra (MDP) · tamaño = padrón DIF. La zona roja marca alta demanda con baja inversión.</span>
      </div>
      <div class="kt-card-content"><div id="c-cuad" class="ej-chart" style="height:380px"></div></div>
    </div>

    <div class="ej-fade kt-card">
      <div class="kt-card-header flex-col items-start gap-1 py-4">
        <h2 class="kt-card-title">Brecha de atención por delegación</h2>
        <span class="text-xs text-secondary-foreground font-normal">Necesidad (demanda + vulnerabilidad) menos respuesta (inversión + obra). A la derecha = desatendida.</span>
      </div>
      <div class="kt-card-content"><div id="c-brecha" class="ej-chart"></div></div>
    </div>

    <div class="ej-fade kt-card">
      <div class="kt-card-header flex-col items-start gap-1 py-4">
        <h2 class="kt-card-title">Perfil multimétrica (radar)</h2>
        <span class="text-xs text-secondary-foreground font-normal">Cada eje normalizado 0–100 respecto al máximo municipal. Usa la leyenda para comparar.</span>
      </div>
      <div class="kt-card-content"><div id="c-radar" class="ej-chart"></div></div>
    </div>

    <div class="ej-fade kt-card">
      <div class="kt-card-header"><h2 class="kt-card-title">Inversión en obra por delegación</h2></div>
      <div class="kt-card-content"><div id="c-treemap" class="ej-chart"></div></div>
    </div>

    <div class="ej-fade kt-card">
      <div class="kt-card-header"><h2 class="kt-card-title">Obras por estatus</h2></div>
      <div class="kt-card-content"><div id="c-est" class="ej-chart"></div></div>
    </div>
  </div>

  <!-- Matriz cruzada -->
  <div class="ej-fade kt-card">
    <div class="kt-card-header flex-col items-start gap-1 py-4">
      <h2 class="kt-card-title">Matriz cruzada por delegación</h2>
      <span class="text-xs text-secondary-foreground font-normal">Intensidad de color = valor relativo dentro de cada columna.</span>
    </div>
    <div class="kt-card-content p-0">
      <div class="kt-scrollable-x-auto">
        <table class="kt-table kt-table-border text-sm">
          <thead>
            <tr>
              <th class="text-start">Delegación</th>
              <?php foreach ($cols as $c): ?><th class="text-end" style="color:<?= $c[2] ?>"><?= $c[1] ?></th><?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($matriz as $d => $v): ?>
            <tr>
              <td class="font-semibold"><?= htmlspecialchars($d) ?></td>
              <?php foreach ($cols as $c):
                $val = $v[$c[0]]; $mx = $maxc[$c[0]] ?: 1; $a = $mx>0 ? round(($val/$mx)*0.55, 3) : 0;
                [$r,$g,$b] = sscanf($c[2], "#%02x%02x%02x");
                $cell = $c[0]==='inv' ? ej_money($val) : number_format($val); ?>
                <td class="text-end tabular-nums" style="background:rgba(<?= $r ?>,<?= $g ?>,<?= $b ?>,<?= $a ?>)"><?= $cell ?></td>
              <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr class="font-bold">
              <td>Total</td>
              <?php foreach ($cols as $c): ?><td class="text-end tabular-nums"><?= $c[0]==='inv' ? ej_money($tot[$c[0]]) : number_format($tot[$c[0]]) ?></td><?php endforeach; ?>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  </div>

<script>
const P = <?= json_encode($payload, JSON_UNESCAPED_UNICODE) ?>;
const short = s => s.replace('Villa ','').replace(' y Hernández','').replace('Santa Rosa Jáuregui','Sta Rosa').replace('Félix Osores Sotomayor','Félix Osores').replace('Felipe Carrillo Puerto','F. Carrillo').replace('Epigmenio González','Epigmenio').replace('Centro Histórico','Centro Hist.');
const peso = v => '$'+v.toLocaleString('es-MX')+' MDP';
const BASE_TEXT = {fontFamily:'Montserrat, system-ui, sans-serif'};

/* ---- KPIs con conteo animado (GSAP) ---- */
document.querySelectorAll('.ej-kpi-val').forEach(el=>{
  const target = parseFloat(el.getAttribute('data-count'))||0;
  if(target<=0){return;}
  const o={v:0};
  gsap.to(o,{v:target,duration:1.3,ease:'power2.out',onUpdate:()=>{el.textContent=Math.round(o.v).toLocaleString('es-MX');}});
});

/* ---- Entrada escalonada de tarjetas ---- */
gsap.to('.ej-fade',{opacity:1,y:0,duration:.6,stagger:.06,ease:'power2.out'});

/* ---- ECharts ---- */
const charts=[];
const mk=(id,opt)=>{const c=echarts.init(document.getElementById(id));c.setOption(opt);charts.push(c);return c;};
window.addEventListener('resize',()=>charts.forEach(c=>c.resize()));

// 1) Cuadrante Demanda × Inversión
(()=>{
  const medT=P.medianas.tickets||0, medI=(P.medianas.inv||0)/1e6;
  const maxDif=Math.max(1,...P.deg.map(d=>d.dif));
  const data=P.deg.map(d=>({name:d.d,value:[d.tickets,d.inv,d.dif],itemStyle:{color:d.color}}));
  mk('c-cuad',{
    textStyle:BASE_TEXT, grid:{left:70,right:30,top:30,bottom:50},
    tooltip:{formatter:p=>`<b>${p.data.name}</b><br/>Tickets: ${p.value[0].toLocaleString('es-MX')}<br/>Inversión: ${peso(p.value[1])}<br/>DIF: ${p.value[2].toLocaleString('es-MX')}`},
    xAxis:{name:'Demanda (tickets)',nameLocation:'middle',nameGap:30,type:'value',splitLine:{show:false}},
    yAxis:{name:'Inversión (MDP)',type:'value',splitLine:{lineStyle:{type:'dashed',opacity:.4}}},
    series:[{
      type:'scatter',data,
      symbolSize:v=>14+34*(v[2]/maxDif),
      label:{show:true,formatter:p=>short(p.data.name),position:'top',fontSize:11,fontWeight:600,color:'#334155'},
      markArea:{silent:true,itemStyle:{color:'rgba(192,57,43,.07)'},data:[[{xAxis:medT,yAxis:0},{xAxis:'max',yAxis:medI}]]},
      markLine:{silent:true,symbol:'none',lineStyle:{type:'dashed',color:'#94a3b8'},
        data:[{xAxis:medT,label:{formatter:'mediana demanda',color:'#94a3b8',fontSize:10}},
              {yAxis:medI,label:{formatter:'mediana inversión',color:'#94a3b8',fontSize:10}}]}
    }]
  });
})();

// 2) Brecha de atención (barras divergentes)
(()=>{
  const rows=[...P.deg].sort((a,b)=>a.score-b.score);
  mk('c-brecha',{
    textStyle:BASE_TEXT, grid:{left:95,right:40,top:20,bottom:30},
    tooltip:{formatter:p=>`<b>${p.name}</b><br/>Índice de brecha: ${p.value>0?'+':''}${p.value}<br/>${p.value>0?'Desatendida (necesidad &gt; respuesta)':'Bien atendida'}`},
    xAxis:{type:'value',splitLine:{lineStyle:{type:'dashed',opacity:.4}}},
    yAxis:{type:'category',data:rows.map(d=>short(d.d)),axisLabel:{fontSize:11}},
    series:[{type:'bar',data:rows.map(d=>({value:d.score,itemStyle:{color:d.score>0?'#c0392b':'#2e9e5b',borderRadius:[0,4,4,0]}})),
      label:{show:true,position:'right',formatter:p=>(p.value>0?'+':'')+p.value,fontSize:11,fontWeight:600}}]
  });
})();

// 3) Radar multimétrica
(()=>{
  const ind=[{name:'Demanda',max:100},{name:'Vulnerab.',max:100},{name:'Inversión',max:100},{name:'Obra',max:100},{name:'Áreas',max:100},{name:'Movilidad',max:100}];
  const ser=P.deg.map(d=>({name:short(d.d),value:[d.norm.tickets*100,d.norm.dif*100,d.norm.inv*100,d.norm.obras*100,d.norm.areas*100,d.norm.qrobici*100],lineStyle:{color:d.color},itemStyle:{color:d.color},areaStyle:{opacity:.05}}));
  const sel={}; P.deg.forEach((d,i)=>sel[short(d.d)]= i<2);  // default: solo top-2 brecha
  mk('c-radar',{
    textStyle:BASE_TEXT, legend:{bottom:0,type:'scroll',selected:sel,textStyle:{fontSize:10}},
    tooltip:{}, radar:{indicator:ind,radius:'62%',axisName:{fontSize:10,color:'#475569'},splitArea:{areaStyle:{opacity:.03}}},
    series:[{type:'radar',data:ser}]
  });
})();

// 4) Treemap inversión
(()=>{
  mk('c-treemap',{
    textStyle:BASE_TEXT,
    tooltip:{formatter:p=>`<b>${p.name}</b><br/>${peso(p.value)}`},
    series:[{type:'treemap',roam:false,nodeClick:false,breadcrumb:{show:false},
      data:P.deg.map(d=>({name:short(d.d),value:d.inv,itemStyle:{color:d.color}})),
      label:{formatter:p=>`${p.name}\n${peso(p.value)}`,fontSize:11},
      levels:[{itemStyle:{borderColor:'#fff',borderWidth:2,gapWidth:2}}]}]
  });
})();

// 5) Obras por estatus (donut)
(()=>{
  mk('c-est',{
    textStyle:BASE_TEXT, tooltip:{trigger:'item',formatter:'{b}: {c} ({d}%)'},
    legend:{bottom:0,textStyle:{fontSize:11}},
    series:[{type:'pie',radius:['45%','70%'],avoidLabelOverlap:true,
      label:{formatter:'{b}\n{c}'},data:P.estatus}]
  });
})();
</script>
<?php require __DIR__ . '/../../views/layout/kt_bottom.php'; ?>
