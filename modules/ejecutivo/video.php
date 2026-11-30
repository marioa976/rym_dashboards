<?php
/**
 * Ejecutivo · Resumen en video (video.php).
 * Reproductor del briefing ejecutivo en video (pieza Remotion de ~26 s). El MP4
 * se sirve como asset estático del portal (assets/video/); la fuente para
 * regenerarlo vive versionada en tools/ejec-video/. Solo lectura.
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';     // guard: require_module('ejecutivo')
require_once __DIR__ . '/lib.php';

$nombre = htmlspecialchars((string)(Auth::user()['nombre'] ?? 'usuario'));
$mp4    = url('assets/video/resumen-ejecutivo.mp4');
$poster = url('assets/video/resumen-ejecutivo-poster.jpg');

$ktTitle  = 'Resumen en video';
$ktActive = 'ejecutivo';
require __DIR__ . '/../../views/layout/kt_top.php';
?>
<style>
  .vd-fade{opacity:0;transform:translateY(14px)}
  .vd-stage{background:linear-gradient(125deg,#07101f,#0b1733 45%,#123576);box-shadow:0 24px 60px -20px rgba(11,23,51,.55)}
  .vd-stage video{display:block;width:100%;height:auto;border-radius:12px}
</style>

  <!-- Hero -->
  <div class="vd-fade rounded-xl p-6 mb-5 text-white relative overflow-hidden" style="background:linear-gradient(120deg,#0b1733,#14224a 45%,#1f3d82)">
    <div class="absolute inset-0 opacity-20" style="background:radial-gradient(circle at 90% 10%,#4f94e0,transparent 42%)"></div>
    <div class="relative flex flex-wrap items-end justify-between gap-3">
      <div>
        <div class="text-xs uppercase tracking-widest opacity-80 mb-1">Centro de Inteligencia de Gobierno</div>
        <h1 class="text-2xl font-bold text-white">Resumen en video</h1>
        <p class="text-sm opacity-90 mt-1"><?= $nombre ?> · el briefing del corte, en 26 segundos. Ideal para abrir una junta de gabinete.</p>
      </div>
      <div class="flex items-center gap-2">
        <a href="briefing.php" class="text-sm font-semibold px-3 py-2 rounded-lg" style="background:rgba(255,255,255,.14);color:#fff">← Centro de Inteligencia</a>
      </div>
    </div>
  </div>

  <!-- Reproductor -->
  <div class="vd-fade mx-auto" style="max-width:960px">
    <div class="vd-stage rounded-xl p-2 sm:p-3">
      <video controls preload="metadata" playsinline poster="<?= e($poster) ?>">
        <source src="<?= e($mp4) ?>" type="video/mp4">
        Tu navegador no puede reproducir el video.
        <a href="<?= e($mp4) ?>">Descárgalo aquí</a>.
      </video>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 mt-4">
      <p class="text-sm text-secondary-foreground max-w-xl">
        Pieza generada a partir de las cifras del corte (inversión, obra, reportes
        ciudadanos, padrón DIF y la delegación de mayor brecha). Es una instantánea:
        para el detalle vivo, usa el
        <a href="briefing.php" class="text-primary font-semibold">Centro de Inteligencia</a>.
      </p>
      <a href="<?= e($mp4) ?>" download class="kt-btn kt-btn-sm kt-btn-outline shrink-0">
        <i class="ki-filled ki-cloud-download"></i> Descargar MP4
      </a>
    </div>
  </div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js"></script>
<script>gsap.to('.vd-fade',{opacity:1,y:0,duration:.6,stagger:.08,ease:'power2.out'});</script>
<?php require __DIR__ . '/../../views/layout/kt_bottom.php'; ?>
