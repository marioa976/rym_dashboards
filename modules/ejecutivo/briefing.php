<?php
/**
 * Ejecutivo · Centro de Inteligencia de Gobierno (briefing.php).
 * No es una tabla más: es un briefing de decisiones. Toma ej_inteligencia()
 * y la convierte en semáforo de alertas, ranking de prioridad de atención,
 * una lectura narrativa generada EN VIVO desde las cifras y recomendaciones
 * accionables. Pensado para gobernar con dato en mano (solo lectura).
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';     // guard: require_module('ejecutivo')
require_once __DIR__ . '/lib.php';

$nombre = htmlspecialchars((string)(Auth::user()['nombre'] ?? 'usuario'));
$kpis = ['obras'=>['n'=>0,'inv'=>0,'term'=>0],'zendesk'=>['n'=>0,'geo'=>0],'dif'=>['n'=>0,'geo'=>0],'areas'=>['n'=>0],'bloque'=>['n'=>0]];
$matriz = []; $qrobici = null; $dbError = null; $intel = ['rows'=>[],'alerts'=>[],'gap'=>[],'medianas'=>[]];
try {
    $pdo = ej_pdo();
    $kpis = ej_kpis($pdo);
    $matriz = ej_matriz($pdo);
    $qrobici = ej_qrobici($pdo);
    $intel = ej_inteligencia($matriz, $kpis, $qrobici);
} catch (Throwable $e) { error_log("[portal] " . $e->getMessage()); $dbError = "No se pudieron cargar los datos."; }

function ej_money($v): string { return $v >= 1e6 ? '$'.number_format($v/1e6,1).' MDP' : '$'.number_format((float)$v); }

$degColor = [
    'Centro Histórico'=>'#005ab2','Epigmenio González'=>'#8e44ad','Felipe Carrillo Puerto'=>'#e0872b',
    'Félix Osores Sotomayor'=>'#c0392b','Josefa Vergara y Hernández'=>'#159c9c',
    'Santa Rosa Jáuregui'=>'#2e9e5b','Villa Cayetano Rubio'=>'#d4a017',
];

$rows = $intel['rows']; $alerts = $intel['alerts']; $gap = $intel['gap'];
$top    = $rows[0] ?? null;                      // mayor brecha (desatendida)
$bottom = $rows ? end($rows) : null;             // menor brecha (sobre-atendida)
reset($rows);

// extremos para la narrativa
$byTickets = $rows; usort($byTickets, fn($a,$b)=>$b['m']['tickets']<=>$a['m']['tickets']);
$byDif     = $rows; usort($byDif,     fn($a,$b)=>$b['m']['dif']<=>$a['m']['dif']);
$byInv     = $rows; usort($byInv,     fn($a,$b)=>$b['m']['inv']<=>$a['m']['inv']);
$maxTk = $byTickets[0] ?? null; $maxDif = $byDif[0] ?? null; $maxInv = $byInv[0] ?? null;

$sevColor = ['alta'=>'#c0392b','media'=>'#e0872b','baja'=>'#2e9e5b'];
$sevLabel = ['alta'=>'Crítica','media'=>'Media','baja'=>'Baja'];
$nAlta = count(array_filter($alerts, fn($a)=>$a['sev']==='alta'));

// payload para gráficas
$payload = ['rows'=>array_map(fn($r)=>[
    'd'=>$r['deleg'],'color'=>$degColor[$r['deleg']]??'#64748b','score'=>$r['score'],
    'tickets'=>$r['m']['tickets'],'inv'=>round($r['m']['inv']/1e6,2),'dif'=>$r['m']['dif'],
    'nec'=>round($r['necesidad']*100),'resp'=>round($r['respuesta']*100),
], $rows), 'medianas'=>$intel['medianas']];

$ktTitle  = 'Centro de Inteligencia';
$ktActive = 'ejecutivo';
require __DIR__ . '/../../views/layout/kt_top.php';
?>
<script src="https://cdn.jsdelivr.net/npm/echarts@5.5.1/dist/echarts.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js"></script>
<style>
  .bf-fade{opacity:0;transform:translateY(14px)}
  .bf-chart{height:340px;width:100%}
  .bf-rank-bar{height:8px;border-radius:4px;transition:width .9s cubic-bezier(.2,.8,.2,1)}
  .bf-num{font-variant-numeric:tabular-nums}
</style>

  <!-- Hero -->
  <div class="bf-fade rounded-xl p-6 mb-5 text-white relative overflow-hidden" style="background:linear-gradient(120deg,#0b1733,#14224a 45%,#1f3d82)">
    <div class="absolute inset-0 opacity-20" style="background:radial-gradient(circle at 90% 10%,#e0872b,transparent 42%)"></div>
    <div class="relative flex flex-wrap items-end justify-between gap-3">
      <div>
        <div class="text-xs uppercase tracking-widest opacity-80 mb-1">Centro de Inteligencia de Gobierno</div>
        <h1 class="text-2xl font-bold text-white">Briefing del Alcalde</h1>
        <p class="text-sm opacity-90 mt-1"><?= $nombre ?> · corte al <?= date('d/m/Y') ?>. Dónde poner el siguiente peso, con dato en mano.</p>
      </div>
      <div class="flex items-center gap-2">
        <a href="video.php" class="text-sm font-semibold px-3 py-2 rounded-lg inline-flex items-center gap-1.5" style="background:#e0872b;color:#fff">
          <i class="ki-filled ki-play"></i> Ver resumen en video
        </a>
        <a href="index.php" class="text-sm font-semibold px-3 py-2 rounded-lg" style="background:rgba(255,255,255,.14);color:#fff">← Volver al tablero</a>
      </div>
    </div>
  </div>

  <?php if ($dbError): ?>
    <div class="rounded-lg border border-destructive/30 bg-destructive/10 text-destructive px-4 py-3 mb-5 text-sm"><?= htmlspecialchars($dbError) ?></div>
  <?php endif; ?>

  <!-- Veredicto ejecutivo (narrativa generada en vivo) -->
  <?php if ($top): ?>
  <div class="bf-fade kt-card mb-5">
    <div class="kt-card-content p-5 text-[15px] leading-relaxed">
      <p class="mb-3">
        Al corte de hoy el municipio ejerce <b><?= ej_money($kpis['obras']['inv']) ?></b> en
        <b><?= number_format($kpis['obras']['n']) ?> obras</b> (<?= $kpis['obras']['term'] ?> terminadas) y
        atiende <b><?= number_format($kpis['zendesk']['n']) ?> reportes</b> ciudadanos y
        <b><?= number_format($kpis['dif']['n']) ?></b> apoyos del padrón DIF.
      </p>
      <p class="mb-3">
        La delegación con <b>mayor brecha entre lo que demanda la ciudadanía y lo que recibe</b> es
        <b style="color:<?= $degColor[$top['deleg']]??'#111' ?>"><?= htmlspecialchars($top['deleg']) ?></b>
        (índice <?= number_format($top['score'],1) ?>): concentra necesidad alta con respuesta por debajo de su nivel.
        <?php if ($bottom && $bottom['deleg'] !== $top['deleg']): ?>
        En el otro extremo, <b style="color:<?= $degColor[$bottom['deleg']]??'#111' ?>"><?= htmlspecialchars($bottom['deleg']) ?></b>
        (<?= number_format($bottom['score'],1) ?>) recibe más respuesta que la que su demanda actual exige.
        <?php endif; ?>
      </p>
      <p>
        <?php if ($maxTk): ?><b><?= htmlspecialchars($maxTk['deleg']) ?></b> es quien más reporta (<?= number_format($maxTk['m']['tickets']) ?> tickets); <?php endif; ?>
        <?php if ($maxDif): ?><b><?= htmlspecialchars($maxDif['deleg']) ?></b> la de mayor vulnerabilidad social (<?= number_format($maxDif['m']['dif']) ?> apoyos DIF); <?php endif; ?>
        <?php if ($maxInv): ?>y <b><?= htmlspecialchars($maxInv['deleg']) ?></b> la de mayor inversión (<?= ej_money($maxInv['m']['inv']) ?>). <?php endif; ?>
        <?php if (($gap['pct_sin_deleg']??0) >= 20): ?>
        <span style="color:#c0392b"><b>Atención:</b> <?= $gap['pct_sin_deleg'] ?>% de los reportes no tiene delegación asignada, así que esta lectura territorial se basa en el <?= 100-$gap['pct_sin_deleg'] ?>% ubicado.</span>
        <?php endif; ?>
      </p>
    </div>
  </div>
  <?php endif; ?>

  <!-- Semáforo de alertas -->
  <div class="bf-fade flex items-center justify-between mb-3">
    <h2 class="text-lg font-bold">Alertas activas</h2>
    <span class="text-sm text-secondary-foreground"><?= count($alerts) ?> en total · <?= $nAlta ?> críticas</span>
  </div>
  <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 mb-6">
    <?php if (!$alerts): ?>
      <div class="kt-card"><div class="kt-card-content p-4 text-sm text-secondary-foreground">Sin alertas: necesidad y respuesta están razonablemente balanceadas.</div></div>
    <?php endif; ?>
    <?php foreach ($alerts as $a): $col=$sevColor[$a['sev']]??'#64748b'; ?>
      <div class="bf-fade kt-card overflow-hidden" style="border-inline-start:5px solid <?= $col ?>">
        <div class="kt-card-content p-4">
          <div class="flex items-center gap-2 mb-1">
            <span class="text-xs font-bold uppercase tracking-wide px-2 py-0.5 rounded" style="background:<?= $col ?>;color:#fff"><?= $sevLabel[$a['sev']]??$a['sev'] ?></span>
            <span class="text-sm font-bold"><?= htmlspecialchars($a['tipo']) ?></span>
          </div>
          <?php if ($a['deleg'] !== '—'): ?><div class="text-sm font-semibold mb-1" style="color:<?= $degColor[$a['deleg']]??'#111' ?>"><?= htmlspecialchars($a['deleg']) ?></div><?php endif; ?>
          <p class="text-sm text-secondary-foreground leading-snug"><?= htmlspecialchars($a['msg']) ?></p>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Ranking de prioridad + gráfica brecha -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-5">
    <div class="bf-fade kt-card">
      <div class="kt-card-header flex-col items-start gap-1 py-4">
        <h2 class="kt-card-title">Prioridad de atención</h2>
        <span class="text-xs text-secondary-foreground font-normal">Ordenado por brecha necesidad − respuesta. Barra roja = pendiente; verde = holgura.</span>
      </div>
      <div class="kt-card-content p-4 flex flex-col gap-3">
        <?php $i=0; foreach ($rows as $r): $i++;
          $w = min(100, abs($r['score'])); $pos = $r['score']>0; ?>
          <div class="flex items-center gap-3">
            <span class="text-sm font-bold w-5 text-secondary-foreground"><?= $i ?></span>
            <div class="flex-1 min-w-0">
              <div class="flex items-center justify-between mb-1">
                <span class="text-sm font-semibold truncate" style="color:<?= $degColor[$r['deleg']]??'#111' ?>"><?= htmlspecialchars($r['deleg']) ?></span>
                <span class="text-sm font-bold bf-num" style="color:<?= $pos?'#c0392b':'#2e9e5b' ?>"><?= $pos?'+':'' ?><?= number_format($r['score'],1) ?></span>
              </div>
              <div class="w-full rounded-full" style="background:#eef2f7;height:8px">
                <div class="bf-rank-bar" data-w="<?= $w ?>" style="width:0%;background:<?= $pos?'#c0392b':'#2e9e5b' ?>"></div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="bf-fade kt-card">
      <div class="kt-card-header flex-col items-start gap-1 py-4">
        <h2 class="kt-card-title">Necesidad vs. respuesta</h2>
        <span class="text-xs text-secondary-foreground font-normal">Ambas normalizadas 0–100. La distancia entre barras es la brecha.</span>
      </div>
      <div class="kt-card-content"><div id="c-nr" class="bf-chart"></div></div>
    </div>
  </div>

  <!-- Recomendaciones -->
  <div class="bf-fade kt-card mb-5">
    <div class="kt-card-header"><h2 class="kt-card-title">Recomendaciones priorizadas</h2></div>
    <div class="kt-card-content p-0">
      <ol class="divide-y divide-border">
        <?php
        $recs = [];
        if ($top) $recs[] = ['Reasignar inversión a '.$top['deleg'], 'Es la mayor brecha del municipio (índice '.number_format($top['score'],1).'). Revisar cartera de obra y programas en esta delegación antes del próximo ejercicio.'];
        foreach ($alerts as $a) if ($a['tipo']==='Déficit de equipamiento') { $recs[] = ['Espacio público en '.$a['deleg'], 'Alta vulnerabilidad social con pocas áreas verdes: evaluar nuevos parques o rehabilitación.']; }
        if (($gap['pct_sin_deleg']??0)>=20) $recs[] = ['Cerrar el hueco de geolocalización', $gap['pct_sin_deleg'].'% de los reportes ('.number_format($gap['tickets_sin_deleg']).') no tienen delegación. Mejorar la captura/geocodificación elevaría la calidad de TODAS estas decisiones.'];
        if ($bottom && $bottom['score']<-10) $recs[] = ['Verificar rendimiento en '.$bottom['deleg'], 'Recibe más respuesta que su demanda actual ('.number_format($bottom['score'],1).'): confirmar que la inversión responde a obra estratégica y no a sobre-asignación.'];
        $ri=0; foreach ($recs as [$t,$d]): $ri++; ?>
          <li class="flex gap-3 p-4">
            <span class="flex-shrink-0 w-7 h-7 rounded-full text-white text-sm font-bold flex items-center justify-center" style="background:#005ab2"><?= $ri ?></span>
            <div><div class="font-semibold text-sm"><?= htmlspecialchars($t) ?></div><div class="text-sm text-secondary-foreground mt-0.5"><?= htmlspecialchars($d) ?></div></div>
          </li>
        <?php endforeach; ?>
      </ol>
    </div>
  </div>

  <!-- Calidad de dato -->
  <div class="bf-fade kt-card">
    <div class="kt-card-header"><h2 class="kt-card-title">Calidad del dato que sostiene estas decisiones</h2></div>
    <div class="kt-card-content p-4 grid grid-cols-2 md:grid-cols-4 gap-4 text-center">
      <?php
      $q = [
        ['Reportes totales', number_format($gap['tickets_total']??0), '#005ab2'],
        ['Geolocalizados', ($gap['pct_geo']??0).'%', ($gap['pct_geo']??0)>=50?'#2e9e5b':'#e0872b'],
        ['Sin delegación', ($gap['pct_sin_deleg']??0).'%', ($gap['pct_sin_deleg']??0)>=20?'#c0392b':'#2e9e5b'],
        ['DIF geolocalizado', number_format($kpis['dif']['geo']??0), '#8e44ad'],
      ];
      foreach ($q as [$l,$v,$c]): ?>
        <div><div class="text-2xl font-bold bf-num" style="color:<?= $c ?>"><?= $v ?></div><div class="text-xs text-secondary-foreground mt-1"><?= $l ?></div></div>
      <?php endforeach; ?>
    </div>
  </div>

<script>
const P = <?= json_encode($payload, JSON_UNESCAPED_UNICODE) ?>;
const short = s => s.replace('Villa ','').replace(' y Hernández','').replace('Santa Rosa Jáuregui','Sta Rosa').replace('Félix Osores Sotomayor','Félix Osores').replace('Felipe Carrillo Puerto','F. Carrillo').replace('Epigmenio González','Epigmenio').replace('Centro Histórico','Centro Hist.');

gsap.to('.bf-fade',{opacity:1,y:0,duration:.6,stagger:.05,ease:'power2.out'});
// animar barras del ranking
setTimeout(()=>document.querySelectorAll('.bf-rank-bar').forEach(b=>{b.style.width=(b.getAttribute('data-w')||0)+'%';}),250);

// Necesidad vs respuesta (barras agrupadas horizontales)
(()=>{
  const rows=[...P.rows];
  const c=echarts.init(document.getElementById('c-nr'));
  c.setOption({
    textStyle:{fontFamily:'Montserrat, system-ui, sans-serif'},
    grid:{left:95,right:30,top:30,bottom:20},
    legend:{top:0,data:['Necesidad','Respuesta']},
    tooltip:{trigger:'axis',axisPointer:{type:'shadow'}},
    xAxis:{type:'value',max:100,splitLine:{lineStyle:{type:'dashed',opacity:.4}}},
    yAxis:{type:'category',data:rows.map(r=>short(r.d)),axisLabel:{fontSize:11}},
    series:[
      {name:'Necesidad',type:'bar',data:rows.map(r=>r.nec),itemStyle:{color:'#c0392b',borderRadius:[0,3,3,0]}},
      {name:'Respuesta',type:'bar',data:rows.map(r=>r.resp),itemStyle:{color:'#005ab2',borderRadius:[0,3,3,0]}},
    ]
  });
  window.addEventListener('resize',()=>c.resize());
})();
</script>
<?php require __DIR__ . '/../../views/layout/kt_bottom.php'; ?>
