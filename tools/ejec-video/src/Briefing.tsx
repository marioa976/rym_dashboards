import React from 'react';
import {AbsoluteFill, Sequence, interpolate, spring, useCurrentFrame, useVideoConfig, Easing} from 'remotion';
import {loadFont} from '@remotion/google-fonts/Montserrat';

const {fontFamily} = loadFont();

// ---- Paleta institucional ----
const NAVY = '#0b1733';
const NAVY2 = '#123576';
const QRO = '#4f94e0';
const CRIT = '#e05a47';
const GOOD = '#43b36b';
const WARN = '#e0a23b';
const FG = '#eaf0fb';
const MUTED = '#9fb6d8';

// ---- Datos del corte (snapshot real) ----
const DATA = {
  fecha: '30 de noviembre de 2026',
  inversionMDP: 1739.8,
  obras: 106,
  terminadas: 78,
  reportes: 117533,
  dif: 55751,
  top: {deleg: 'Felipe Carrillo Puerto', score: 35.1, tickets: 13102, invMDP: 121.6},
  holgada: {deleg: 'Santa Rosa Jáuregui', score: -50.9},
  gapPct: 29.7,
  gapN: 34876,
};

const nf = (n: number) => Math.round(n).toLocaleString('es-MX');

const Bg: React.FC = () => {
  const frame = useCurrentFrame();
  const x = interpolate(frame, [0, 780], [20, 80]);
  return (
    <AbsoluteFill style={{background: `linear-gradient(125deg, #07101f, ${NAVY} 45%, ${NAVY2})`}}>
      <AbsoluteFill
        style={{
          background: `radial-gradient(circle at ${x}% 18%, rgba(79,148,224,0.28), transparent 42%)`,
        }}
      />
    </AbsoluteFill>
  );
};

const Eyebrow: React.FC<{children: React.ReactNode; color?: string}> = ({children, color = MUTED}) => (
  <div style={{fontFamily, fontSize: 30, letterSpacing: 8, textTransform: 'uppercase', color, fontWeight: 600}}>
    {children}
  </div>
);

// ---- Escena 1: intro ----
const Intro: React.FC = () => {
  const frame = useCurrentFrame();
  const {fps} = useVideoConfig();
  const s = spring({frame, fps, config: {damping: 200}});
  const y = interpolate(s, [0, 1], [40, 0]);
  const line = interpolate(frame, [12, 45], [0, 520], {extrapolateLeft: 'clamp', extrapolateRight: 'clamp', easing: Easing.out(Easing.cubic)});
  return (
    <AbsoluteFill style={{justifyContent: 'center', paddingLeft: 160}}>
      <div style={{opacity: s, transform: `translateY(${y}px)`}}>
        <Eyebrow color="#9fc0ea">Querétaro · Inteligencia de Gobierno</Eyebrow>
        <div style={{fontFamily, fontSize: 120, fontWeight: 700, color: '#fff', lineHeight: 1.02, marginTop: 14}}>
          Briefing del Alcalde
        </div>
        <div style={{height: 6, width: line, background: QRO, borderRadius: 3, marginTop: 24}} />
        <div style={{fontFamily, fontSize: 34, color: MUTED, marginTop: 28, opacity: interpolate(frame, [30, 55], [0, 1], {extrapolateLeft: 'clamp', extrapolateRight: 'clamp'})}}>
          Gobernar con dato en mano · corte al {DATA.fecha}
        </div>
      </div>
    </AbsoluteFill>
  );
};

// ---- Escena 2: KPIs ----
const Kpi: React.FC<{label: string; value: number; prefix?: string; suffix?: string; sub: string; color: string; delay: number; decimals?: number}> = ({label, value, prefix = '', suffix = '', sub, color, delay, decimals = 0}) => {
  const frame = useCurrentFrame();
  const {fps} = useVideoConfig();
  const appear = spring({frame: frame - delay, fps, config: {damping: 200}});
  const counted = interpolate(frame - delay, [0, 45], [0, value], {extrapolateLeft: 'clamp', extrapolateRight: 'clamp', easing: Easing.out(Easing.cubic)});
  const shown = decimals ? counted.toLocaleString('es-MX', {minimumFractionDigits: decimals, maximumFractionDigits: decimals}) : nf(counted);
  return (
    <div style={{opacity: appear, transform: `translateY(${interpolate(appear, [0, 1], [30, 0])}px)`, borderTop: `5px solid ${color}`, background: 'rgba(255,255,255,0.04)', borderRadius: 18, padding: '38px 42px', width: 460}}>
      <div style={{fontFamily, fontSize: 26, letterSpacing: 2, textTransform: 'uppercase', color, fontWeight: 700}}>{label}</div>
      <div style={{fontFamily, fontSize: 92, fontWeight: 700, color: FG, lineHeight: 1.05, marginTop: 8, fontVariantNumeric: 'tabular-nums'}}>
        {prefix}{shown}{suffix}
      </div>
      <div style={{fontFamily, fontSize: 28, color: MUTED, marginTop: 6}}>{sub}</div>
    </div>
  );
};

const Kpis: React.FC = () => {
  const frame = useCurrentFrame();
  return (
    <AbsoluteFill style={{justifyContent: 'center', alignItems: 'center'}}>
      <div style={{opacity: interpolate(frame, [0, 15], [0, 1], {extrapolateRight: 'clamp'})}}>
        <Eyebrow>El municipio hoy</Eyebrow>
      </div>
      <div style={{display: 'flex', gap: 40, marginTop: 50}}>
        <Kpi label="Inversión" value={DATA.inversionMDP} prefix="$" suffix=" MDP" decimals={1} sub={`${DATA.obras} obras · ${DATA.terminadas} terminadas`} color={QRO} delay={10} />
        <Kpi label="Reportes" value={DATA.reportes} sub="atención ciudadana" color="#6aa6ec" delay={25} />
        <Kpi label="Padrón DIF" value={DATA.dif} sub="apoyos sociales" color="#b98ad8" delay={40} />
      </div>
    </AbsoluteFill>
  );
};

// ---- Escena 3: prioridad ----
const Priority: React.FC = () => {
  const frame = useCurrentFrame();
  const {fps} = useVideoConfig();
  const appear = spring({frame, fps, config: {damping: 200}});
  const barW = interpolate(frame, [25, 70], [0, 760], {extrapolateLeft: 'clamp', extrapolateRight: 'clamp', easing: Easing.out(Easing.cubic)});
  const score = interpolate(frame, [25, 70], [0, DATA.top.score], {extrapolateLeft: 'clamp', extrapolateRight: 'clamp', easing: Easing.out(Easing.cubic)});
  const pulse = 1 + 0.06 * Math.sin(frame / 6);
  return (
    <AbsoluteFill style={{justifyContent: 'center', paddingLeft: 160, paddingRight: 160}}>
      <div style={{opacity: appear}}>
        <div style={{display: 'flex', alignItems: 'center', gap: 20}}>
          <div style={{width: 26, height: 26, borderRadius: '50%', background: CRIT, transform: `scale(${pulse})`}} />
          <Eyebrow color={CRIT}>Prioridad de atención #1</Eyebrow>
        </div>
        <div style={{fontFamily, fontSize: 96, fontWeight: 700, color: '#fff', marginTop: 16}}>{DATA.top.deleg}</div>
        <div style={{fontFamily, fontSize: 34, color: MUTED, marginTop: 10, maxWidth: 1200}}>
          La mayor brecha entre lo que la gente pide y lo que recibe: alta demanda ({nf(DATA.top.tickets)} reportes) con la menor inversión (${DATA.top.invMDP} MDP).
        </div>
        <div style={{marginTop: 50, display: 'flex', alignItems: 'center', gap: 28}}>
          <div style={{height: 34, width: barW, background: `linear-gradient(90deg, ${CRIT}, #ff8566)`, borderRadius: 17}} />
          <div style={{fontFamily, fontSize: 64, fontWeight: 700, color: CRIT, fontVariantNumeric: 'tabular-nums'}}>+{score.toFixed(1)}</div>
        </div>
        <div style={{fontFamily, fontSize: 26, color: MUTED, marginTop: 14}}>Índice de brecha necesidad − respuesta (en contraste, {DATA.holgada.deleg}: {DATA.holgada.score})</div>
      </div>
    </AbsoluteFill>
  );
};

// ---- Escena 4: hueco de dato ----
const Gap: React.FC = () => {
  const frame = useCurrentFrame();
  const {fps} = useVideoConfig();
  const appear = spring({frame, fps, config: {damping: 200}});
  const pct = interpolate(frame, [15, 60], [0, DATA.gapPct], {extrapolateLeft: 'clamp', extrapolateRight: 'clamp', easing: Easing.out(Easing.cubic)});
  const ring = interpolate(frame, [15, 70], [0, DATA.gapPct / 100], {extrapolateLeft: 'clamp', extrapolateRight: 'clamp', easing: Easing.out(Easing.cubic)});
  const R = 180;
  const C = 2 * Math.PI * R;
  return (
    <AbsoluteFill style={{justifyContent: 'center', alignItems: 'center'}}>
      <div style={{opacity: appear, display: 'flex', alignItems: 'center', gap: 90}}>
        <div style={{position: 'relative', width: 440, height: 440}}>
          <svg width={440} height={440} style={{transform: 'rotate(-90deg)'}}>
            <circle cx={220} cy={220} r={R} stroke="rgba(255,255,255,0.1)" strokeWidth={30} fill="none" />
            <circle cx={220} cy={220} r={R} stroke={WARN} strokeWidth={30} fill="none" strokeLinecap="round" strokeDasharray={C} strokeDashoffset={C * (1 - ring)} />
          </svg>
          <div style={{position: 'absolute', inset: 0, display: 'flex', flexDirection: 'column', justifyContent: 'center', alignItems: 'center'}}>
            <div style={{fontFamily, fontSize: 120, fontWeight: 700, color: FG, fontVariantNumeric: 'tabular-nums'}}>{pct.toFixed(1)}%</div>
          </div>
        </div>
        <div style={{maxWidth: 740}}>
          <Eyebrow color={WARN}>Punto ciego · calidad de dato</Eyebrow>
          <div style={{fontFamily, fontSize: 54, fontWeight: 700, color: '#fff', marginTop: 16, lineHeight: 1.12}}>
            {nf(DATA.gapN)} reportes sin delegación asignada
          </div>
          <div style={{fontFamily, fontSize: 32, color: MUTED, marginTop: 20, lineHeight: 1.4}}>
            Casi 3 de cada 10 reportes no se pueden ubicar en el territorio. Cerrar este hueco elevaría la calidad de todas las decisiones del tablero.
          </div>
        </div>
      </div>
    </AbsoluteFill>
  );
};

// ---- Escena 5: cierre ----
const Outro: React.FC = () => {
  const frame = useCurrentFrame();
  const {fps} = useVideoConfig();
  const s = spring({frame, fps, config: {damping: 200}});
  return (
    <AbsoluteFill style={{justifyContent: 'center', alignItems: 'center'}}>
      <div style={{opacity: s, transform: `scale(${interpolate(s, [0, 1], [0.94, 1])})`, textAlign: 'center'}}>
        <Eyebrow color="#9fc0ea">Querétaro con Futuro</Eyebrow>
        <div style={{fontFamily, fontSize: 86, fontWeight: 700, color: '#fff', marginTop: 18}}>Centro de Inteligencia de Gobierno</div>
        <div style={{fontFamily, fontSize: 32, color: MUTED, marginTop: 20}}>Tablero ejecutivo · datos cruzados por delegación · en vivo</div>
      </div>
    </AbsoluteFill>
  );
};

// Transición: fundido entre escenas
const Scene: React.FC<{children: React.ReactNode; dur: number}> = ({children, dur}) => {
  const frame = useCurrentFrame();
  const o = interpolate(frame, [0, 12, dur - 12, dur], [0, 1, 1, 0], {extrapolateLeft: 'clamp', extrapolateRight: 'clamp'});
  return <AbsoluteFill style={{opacity: o}}>{children}</AbsoluteFill>;
};

export const Briefing: React.FC = () => {
  return (
    <AbsoluteFill style={{backgroundColor: NAVY}}>
      <Bg />
      <Sequence durationInFrames={105}><Scene dur={105}><Intro /></Scene></Sequence>
      <Sequence from={105} durationInFrames={165}><Scene dur={165}><Kpis /></Scene></Sequence>
      <Sequence from={270} durationInFrames={210}><Scene dur={210}><Priority /></Scene></Sequence>
      <Sequence from={480} durationInFrames={150}><Scene dur={150}><Gap /></Scene></Sequence>
      <Sequence from={630} durationInFrames={150}><Scene dur={150}><Outro /></Scene></Sequence>
    </AbsoluteFill>
  );
};
