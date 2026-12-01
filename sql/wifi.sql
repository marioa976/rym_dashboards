-- =====================================================================
--  WiFi gratuito municipal — tabla + carga + delegación por geometría.
--  Puntos de conexión WiFi gratuita del municipio (listado oficial con
--  coordenadas). NO es un módulo de menú: es una fuente geográfica que
--  consume el tablero EJECUTIVO (capa del mapa + KPI + matriz por deleg).
--  Mismo patrón que areas_verdes: la delegación REAL se deriva con
--  ST_Contains contra delegaciones_geo (KMZ oficial), no del domicilio.
--  Coords recuperadas por geocodificación para los que venían con
--  longitude=0 (la latitud original era válida); 176 U.D. San Pablo
--  queda sin ubicar (no se pudo confirmar su longitud).
--  Idempotente: re-ejecutar deja el mismo estado (recarga el catálogo).
-- =====================================================================
SET NAMES utf8mb4;
USE portal_qro;

-- 1) Tabla del catálogo --------------------------------------------------
CREATE TABLE IF NOT EXISTS wifi_puntos (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  no_orig         INT UNSIGNED NULL COMMENT 'id del listado original',
  nombre          VARCHAR(255) NOT NULL,
  direccion       VARCHAR(500) NULL,
  lat             DECIMAL(10,7) NULL,
  lng             DECIMAL(10,7) NULL COMMENT 'NULL = sin ubicar',
  delegacion_geo  VARCHAR(120) NULL COMMENT 'delegación por geometría (ST_Contains)',
  activo          TINYINT(1) NOT NULL DEFAULT 1,
  creado_en       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_deleg (delegacion_geo),
  KEY idx_coord (lat, lng)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE wifi_puntos ADD COLUMN IF NOT EXISTS delegacion_geo VARCHAR(120) NULL AFTER lng;

-- 2) Carga inicial (idempotente: limpia y recarga) -----------------------
DELETE FROM wifi_puntos;
ALTER TABLE wifi_puntos AUTO_INCREMENT = 1;

INSERT INTO wifi_puntos (no_orig, nombre, direccion, lat, lng) VALUES
(74, 'JARDÍN MONUMENTO NIÑOS HEROES', 'Calle Paseo Niños Heroes 32, Niños Heroes, 76010 Santiago de Querétaro, Qro.', 20.5892596, -100.4085917),
(75, 'JARDÍN MONUMENTO PLAZA DEL ESTUDIANTE', 'Av Tecnológico 03, Centro, 76000 Santiago de Querétaro, Qro.', 20.5906623, -100.4051984),
(76, 'JARDIN DE LOS PLATITOS', 'Avenida Universidad 14, Centro, 76165 Santiago de Querétaro, Qro.', 20.5985892, -100.3945544),
(77, 'PARQUE ALCANFORES SUR', 'Gustavo Adolfo Bécquer, Parque los Alcanfores Secc Nte, 76156 Santiago de Querétaro, Qro.', 20.6023381, -100.4046850),
(78, 'PARQUE ALCANFORES NORTE', '76150, Jesús Romero Flores 116, Parque los Alcanfores Secc Sur, Santiago de Querétaro, Qro.', 20.6006599, -100.4073426),
(81, 'PARQUE COL. SAN PABLO', 'San Pablo III, 76121 Santiago de Querétaro, Qro.', 20.6278178, -100.4147280),
(82, 'PARQUE COL. DESARROLLO SAN PABLO 1', '76121, Tezcaltipoca 401, San Pablo IV, Santiago de Querétaro, Qro.', 20.6263448, -100.4186570),
(83, 'PARQUE COL. EL TINTERO', 'Vía Láctea 408, El Tintero, 76134 Santiago de Querétaro, Qro.', 20.6057104, -100.4360524),
(85, 'PLAZA DE SANTA MARIA MAGDALENA', 'Priv. Miguel Hidalgo 17A, 76137 Santa María Magdalena, Qro.', 20.5982827, -100.4476573),
(86, 'PARQUE COL. FUENTES RESIDENCIAL', '76137, Mar Egeo 104, Fuentes Residencial, Santiago de Querétaro, Qro.', 20.5956885, -100.4267497),
(88, 'PARQUE EJIDO MODELO', 'Modelo, 76177 Santiago de Querétaro, Qro.', 20.5813858, -100.4221609),
(90, 'PARQUE COL. LAS TERESAS 1', 'Hacienda Tierra Blanca 103, Residencial Parque La Gloria, Las Teresas, 76138 Santiago de Querétaro, Qro.', 20.5971180, -100.4334558),
(91, 'PARQUE COL. LAS TERESAS 2', 'Hacienda Tequisquiapan 502-530, Residencial Parque La Gloria, Las Teresas, 76138 Santiago de Querétaro, Qro.', 20.5972807, -100.4324707),
(92, 'PARQUE SAN ANTONIO DEL MAUREL - KELLOGGS', 'San Antonio del Maurel, 76137 Santiago de Querétaro, Qro.', 20.5951273, -100.4250981),
(94, 'PARQUE VASCONCELOS Y JUAN RULFO', 'C. Juan Rulfo 423, Plutarco Elias Calles, 76134 Santiago de Querétaro, Qro.', 20.6113066, -100.4426699),
(95, 'CENTRO COMUNITARIO CULTURAL FELIPE CARRILLO (CASA CULTURA)', 'Gabriela Mistral 130, Felipe Carrillo Puerto, 76139 Santiago de Querétaro, Qro.', 20.6034531, -100.4232078),
(97, 'PARQUE SEDESOL RUBEN JARAMILLO', 'C. Ingenio Consepcion, San Pedro Martir, 76117 Santa María Magdalena, Qro.', 20.6206964, -100.4703524),
(98, 'UNIDAD DEPORTIVA BELEN 1 / CDC CERRITO COLORADO', 'Av. Belén 6750, Lomas de San Pedrito, 76148 Santiago de Querétaro, Qro.', 20.6498177, -100.4055476),
(99, 'JARDIN COL. AZTECA', 'zona dos extendida, Azteca, 76085 Santiago de Querétaro, Qro.', 20.5605340, -100.3842788),
(100, 'PARQUE COL. COMERCIANTES', 'zona dos extendida, Comerciantes, 76087 Santiago de Querétaro, Qro.', 20.5603573, -100.3828518),
(101, 'PARQUE COL. LAZARO CARDENAS', 'Cto Lázaro Cárdenas, zona dos extendida, Lazaro, 76087 Santiago de Querétaro, Qro.', 20.5563767, -100.3811324),
(102, 'PARQUE COL. UNIVERSO 2000', '76800, Infinito 104, Universo 2000, Santiago de Querétaro, Qro.', 20.5510940, -100.3822766),
(103, 'PARQUE COL. PLAZAS DEL SOL', 'Avenida Ayuntamiento 116, Plazas del Sol 2da Secc, 76099 Santiago de Querétaro, Qro.', 20.5722645, -100.3755143),
(104, 'PARQUE COL. CUITLAHUAC 2DA SECCION', 'Villas del Cimatario, Cuitlahuac, 76087 Santiago de Querétaro, Qro.', 20.5509711, -100.3784268),
(105, 'PARQUE COLINAS DEL CIMATARIO', 'Colinas del Cimatario, 76090 Santiago de Querétaro, Qro.', 20.5601617, -100.3685280),
(106, 'PARQUE LOMAS DEL MARQUÉS', 'C. Marqués de Villa Manrique 134, Lomas del Marques, 76146 Santiago de Querétaro, Qro.', 20.6100189, -100.3648476),
(109, 'CDC EPIGMENIO (PATIO 2)', 'Nacional, 76148 Santiago de Querétaro, Qro.', 20.6584898, -100.4052475),
(110, 'BIBLIOTECA MUNICIPAL HERCULES', 'Emeterio González 122, Hercules, 76129 Santiago de Querétaro, Qro.', 20.6018592, -100.3554887),
(112, 'POSTE CARPA LAS AMERICAS (ARCO TECHO)', 'C. Cerro del Tzirate 217, Las Americas, 76121 Santiago de Querétaro, Qro.', 20.6234608, -100.4128875),
(113, 'PARQUE COL. RANCHO BELLAVISTA', '76134 Santiago de Querétaro, Qro.', 20.6063071, -100.4498733),
(114, 'PARQUE JARDINES DEL VALLE I', 'La Aurora, 76137 Santiago de Querétaro, Qro.', 20.5951115, -100.4513796),
(115, 'PARQUE JARDINES DEL VALLE II', 'Calle Jdn. del Edén, Jardines del Valle, 76137 Santa María Magdalena, Qro.', 20.5952028, -100.4494640),
(116, 'PARQUE COL. SANTA MONICA 2DA. SECCION', 'Calle Cerrada Urbanización LB, Santa Monica 2da Sección, Santiago de Querétaro, Qro., Calle Cerrada Urb. LB, Sta Monica 2da Secc, Santiago de Querétaro, Qro.', 20.6014064, -100.4419911),
(117, 'VIEJA ESTACION', 'C. Héroe de Nacozari S/N, Centro, 76000 Santiago de Querétaro, Qro.', 20.6012041, -100.3963753),
(118, 'UNIDAD DEPORTIVA JURICA,CALLE CAMELINA, COL. JURICA', 'La Campana, 76100 Santiago de Querétaro, Qro.', 20.6781369, -100.4493016),
(119, 'UNIDAD DEPORTIVA LAS AMERICAS,AV. CERRO DEL SOMBRERETE S/N, COL. LAS AMERICAS', 'Adolfo López Mateos, Las Americas, 76121 Santiago de Querétaro, Qro.', 20.6212135, -100.4117507),
(120, 'PARQUE EL PANTANO,ANDADOR LAZARO CARDENAS S/N, COL. CARRILLO PUERTO', 'Lázaro Cárdenas 104-172, Los Tabachines, 76139 Santiago de Querétaro, Qro.', 20.6079187, -100.4236674),
(121, 'PARQUE VILLAS DE SANTIAGO, ENTRE CALLE SANTIAGO DE MACHACA Y SANTIAGO MEXQUITITLAN, SOL. VILLAS DE SANTIAGO', 'Santiago Mexquiquitlan 115, Villas de Santiago, 76148 Santiago de Querétaro, Qro.', 20.6536635, -100.3977875),
(122, 'PARQUE SOLIDARIDAD (NUEVO HORIZONTE)CALLE 1 S/N Y AV. PIE DE LA CUESTA, COL. NUEVO HORIZONTE', 'Cl. 1 62, Nuevo Horizonte, 76125 Santiago de Querétaro, Qro.', 20.6364215, -100.4065757),
(123, 'PARQUE LA JOYA,CALLE MARIO MORENO NUM. 102 COL. LA JOYA', 'La Joya, 76180 Santiago de Querétaro, Qro.', 20.5707670, -100.4182091),
(124, 'CANCHAS SANTA MARIA MAGDALENA (DOS CAMPOS DE SOCCER),AVENIDA MIGUEL HIDALGO, ENTRE CALLE INDEPENDENCIA Y AVENIDA TLACOTE', '76200, Av Miguel Hidalgo 66, 76200 Santa María Magdalena, Qro.', 20.5910875, -100.4461470),
(125, 'PARQUE ALFALFARES 1 ( 3 CANCHAS DE FUTBOL 7),CAMINO SAN PEDRO MARTIR S/N COLINA, LOMA DE SANTA CRUZ', 'Camino San Pedro Mártir s/n Colina, Loma de Sta. Cruz, Santiago de Querétaro, Qro.', 20.6230339, -100.4515589),
(127, 'PARQUE LA JOYA II', 'La Joya, 76180 Santiago de Querétaro, Qro.', 20.5702355, -100.4186090),
(128, 'PLAZUELA MARIANO DE LAS CASAS', 'Centro, 76000 Santiago de Querétaro, Qro.', 20.5883972, -100.3965659),
(129, 'PARQUE COL. LINDAVISTA', 'Linda Vista, 76168 Santiago de Querétaro, Qro.', 20.6053160, -100.3909732),
(130, 'PARQUE CERRITO COLORADO 1', 'Otomíes 701, Cerrito Colorado, 76116 Santiago de Querétaro, Qro.', 20.6328406, -100.4596013),
(131, 'PARQUE LINEAL AVE.DE LA LUZ 2', 'Cerrito Colorado, 76116 Santiago de Querétaro, Qro.', 20.6335908, -100.4625678),
(133, 'PARQUE COL. GEOPLAZAS', 'Av Begonias, Geoplazas, 76116 Santiago de Querétaro, Qro.', 20.6255579, -100.4573406),
(134, 'PARQUE COL. ROMA', 'C. Genova Sur 406, Villas del Cimatario, Roma, 76087 Santiago de Querétaro, Qro.', 20.5550152, -100.3787903),
(135, 'PARQUE ALCANFORES NORTE', 'Gustavo Adolfo Bécquer, Parque los Alcanfores Secc Nte, 76156 Santiago de Querétaro, Qro.', 20.6023868, -100.4045978),
(136, 'PARQUE COL. DESARROLLO SAN PABLO 2-B', 'Desarrollo San Pablo, 76125 Santiago de Querétaro, Qro.', 20.6223124, -100.4083540),
(137, 'PARQUE COL. FOVISSSTE 1ER SECCION', 'Instituto de Fomento Agropecuario 103, Desarrollo San Pablo, 76125 Santiago de Querétaro, Qro.', 20.6204395, -100.4082685),
(138, 'CCQ', 'Prol. Bernardo Quintana 10000, Centro Sur, 76090 Santiago de Querétaro, Qro.', 20.5584583, -100.3604437),
(142, 'JARDIN PLAZA DE ARMAS', 'Av. Luis Pasteur Sur 8, Centro, 76000 Santiago de Querétaro, Qro.', 20.5929975, -100.3897143),
(143, 'ATRIO LA CRUZ', 'C. Manuel Acuña 35, La Santa Cruz, La Cruz, 76020 Santiago de Querétaro, Qro.', 20.5930266, -100.3841794),
(144, 'JARDIN DE LA CORREGIDORA', 'C. Corregidora, Centro, 76000 Santiago de Querétaro, Qro.', 20.5942061, -100.3917360),
(145, 'JARDIN STA CLARA', 'C. Francisco I. Madero 42, Centro, 76000 Santiago de Querétaro, Qro.', 20.5920864, -100.3940683),
(146, 'PARQUE CARRETAS', 'Av Plateros 508, Carretas, 76050 Santiago de Querétaro, Qro.', 20.5914709, -100.3718212),
(148, 'MERCADO LAS FLORES', 'Calle Luis M. Vega, zona dos extendida, Las Misiones, 76030 Santiago de Querétaro, Qro.', 20.5779468, -100.3903238),
(149, 'MERCADO JOSE MARIA', 'C. Sonora 25, Obrera, 76130 Santiago de Querétaro, Qro.', 20.6204158, -100.4243686),
(150, 'MDO. HIDALGO', 'Calle Ezequiel Montes, Delegación Centro Histórico, 76000, Santiago Querétaro', 20.5928777, -100.3988086),
(151, 'MDO. LAZARO CARDENAS', '76087, Lázaro Cárdenas, 76087 Santiago de Querétaro, Qro.', 20.5570884, -100.3815982),
(152, 'PANTEON HERCULES', 'Del Ferrocarril 60, El Bosque, 76146 Santiago de Querétaro, Qro.', 20.6044735, -100.3643135),
(153, 'ALAMEDA NORTE', 'C. Campesinos, San Pedrito Peñuelas I, 76148 Santiago de Querétaro, Qro.', 20.6394815, -100.3975725),
(155, 'LOMAS DE SAN PEDRITO (PORTAL EL TOPO)', '76125, Portal del Topo 1, Lomas de San Pedrito, Santiago de Querétaro, Qro.', 20.6489482, -100.3971895),
(156, 'PARQUE LAS AZUCENAS', 'Remedios Varo 38, Las Azucenas, 76116 Santiago de Querétaro, Qro.', 20.6336132, -100.4735989),
(157, 'DOLORES DEL RIO', 'Blvd. Dolores del Río 428, La Joya, 76180 Santiago de Querétaro, Qro.', 20.5674611, -100.4199508),
(158, 'PARQUE LAS PLAZAS', '76180 de, P.º Las Plazas 9, Santiago de Querétaro, Qro.', 20.5695210, -100.4156870),
(159, 'JARDINES DE LA HACIENDA', 'Hacienda Ajuchitlán 210, Jardines de la Hacienda, 76180 Santiago de Querétaro, Qro.', 20.5710821, -100.4131645),
(160, 'PARQUE CALESA', 'Av. del Río Pte. 6, La Peñita, 76024 Santiago de Querétaro, Qro.', 20.6011860, -100.3728623),
(162, 'PARQUE LIBERTAD', 'Guadalupe Victoria 428, Felipe Carrillo Puerto, 76138 Santiago de Querétaro, Qro.', 20.6107082, -100.4298529),
(163, 'PLAZA CIVICA', 'Altamirano 11, esq con, Morelos, San Pedro Martir, 76117 Santiago de Querétaro, Qro.', 20.6173162, -100.4702910),
(164, 'MDO. LINDAVISTA', 'C. Jiménez 20A, Linda Vista, 76160 Santiago de Querétaro, Qro.', 20.6029568, -100.3962993),
(167, 'MISION CARRILLO', 'C. Maciso Tibesti 398, Misión de Carrillo, 76116 Santiago de Querétaro, Qro.', 20.6453870, -100.4635730),
(168, 'LA LOMA IX', 'Sierra Morena 4113-4107, Loma IX, 76117 San Pedro Martir, Qro.', 20.6235190, -100.4765160),
(169, 'CERRO DE LAS CAMPANAS', 'Museo de la Magia del Pasado, Circuito Cerro de las Campanas, Delegación Centro Histórico, 76017 Santiago de Querétaro, QUE, México', 20.5930320, -100.4107900),
(170, 'PARQUE CHOLES', 'Choles 417, Cerrito Colorado, 76116 Santiago de Querétaro, Qro.', 20.6392642, -100.4691569),
(171, 'JARDIN COPENHAGUE', 'Copenhague & Estocolmo, Los Sauces, 76114 Santiago de Querétaro, Qro.', 20.6247641, -100.4462987),
(172, 'JARDIN LIVERPOOL', 'Liverpool 204, Los Sauces, 76114 Santiago de Querétaro, Qro.', 20.6231794, -100.4458241),
(173, 'U.D. MAXEI', 'Las Huertas 103, Zona Dos Extendida. Vista Alegre 3ra Secc. 76074. Santiago de Qro.', 20.5651077, -100.3797527),
(174, 'C.D.C. SANTA ROSA JAUREGUI', 'Oceanía 232, Continental. Santa rosa Jáuregui, 76220.', 20.7476012, -100.4523338),
(175, 'U.D. EL SOL', 'Av. Felipe Carrillo Puerto. Puente del Sol II. 76114', 20.6163836, -100.4385269),
(176, 'U.D. SAN PABLO', 'Blvd. Bernardo Quintana 5410 LB, San Pablo, 76159', 20.6201996, NULL),
(177, 'U.D. JURIQUILLA', 'Blvd. Villas del Mesón S/N, Juriquilla, 76226', 20.7074701, -100.4625380),
(178, 'U.D. 06 LA PURISIMA', 'Del Deporte 7, Hércules, 76069.', 20.6035340, -100.3662708),
(180, 'U.D. BELEN', 'Av. Belén 6750, Lomas de San Pedrito, 76148.', 20.6497756, -100.4055526),
(182, 'UD JOSE MARIA TRUCHUELO', 'Av. 4, Lomas de Casa Blanca, 76080', 20.5705837, -100.3999600),
(184, 'U.D. PASEOS DE SAN MIGUEL', 'Av. San Miguel. 76118', 20.6575619, -100.4720039),
(185, 'C.D.C. CERRITO COLORADO', 'Zacapoaxtlas 37, Cerrito Colorado, 76116', 20.6345962, -100.4648217),
(186, 'U.D. JOSEFA ORTIZ DE DOMINGUEZ', 'Sierra de Zimapán S/N, Centro, 76000', 20.5841579, -100.3779152),
(187, 'LOMAS REFORMA', 'Reforma Agraria 2da Secc, 76086', 20.5601416, -100.3865127),
(188, 'U.D. LA ESTACION', 'Héroe de Nacozari 39. Las Rosas, 76164', 20.6009350, -100.3980949),
(189, 'BICENTENARIO', 'Melcho Ocampo Poniente 3- C, 76220, Santa Rosa Jáuregui', 20.7355315, -100.4487269),
(190, 'C.D.C ALFALFARES', 'Camino a San Pedro Mártir S/N, Colina, Loma de Santa Cruz.', 20.6244314, -100.4515589),
(192, 'PARQUE TONATIUH', 'Arcángel Gabriel 176, El Arcangel, 76113 Santiago de Querétaro, Qro.', 20.6128987, -100.4507868),
(193, 'PARADA DE AUTOBÚS UNAM-UVM', 'Blvd. Villas de Mesón, Juriquilla. 76230. Sobre camellón entre UNAM y UVM. Entre Blvd. Universitario y Blvd. De la Campana.', 20.7056410, -100.4451290),
(194, 'PARADA DE AUTOBÚS UAQ', 'Av. De las Ciencias, Rancho Largo. 76230. Sobre camellón frente a la Fac. de Ciencias de la UAQ. Entre 20 de Noviembre y Blvd. Del Mesón', 20.7018504, -100.4412941),
(195, 'CENTRO DE NEGOCIOS UAQ', 'Blvd. Villas de Mesón. Rancho Largo. 76230. Sobre camellón frende al Centro de Negocios de la UAQ. Entre Camino Real y Blvd. De las Campanas', 20.7052330, -100.4414410),
(196, 'NUEVO JURIQUILLA', 'Blvd. Villas de Mesón. Rancho Largo. 76230. Sobre camellón frende al Restaurante el Farito de Mazatlán. Entre c. 3 y Carr. Sna luis Potosí.', 20.7055129, -100.4388458),
(197, 'SUBCOMANDANCIA SANTA ROSA', 'C. 20 de Noviembre. Centro, SRJ. 76220. Frente a la Secretaría de Seguridad Pública Municipal. Entre Oceanía y Cuauhtémoc.', 20.7460420, -100.4529880),
(198, 'COBAQ 9', 'C. 20 de Noviembre. Zapata, SRJ. 76220. Entre Vicente Guerrero y M. Matamoros.', 20.7452220, -100.4514220),
(199, 'CASA HOGAR LIMA', 'C. 20 de Noviembre. Santa Lucía, SRJ. 76220. Entre América y José María Morelos.', 20.7451920, -100.4502890),
(200, 'CENTRAL CAMIONERA', 'C. Josefa Ortíz de Domínguez. Centro, SRJ. 76220. Entre Morelos y Vicente Guerrero.', 20.7442860, -100.4500160),
(201, 'ICATEQ', 'C. Vicente Guerrero. Centro, SRJ. 76220. Entre Los Laureles y M. Matamoros.', 20.7440400, -100.4508510),
(204, 'PARQUE BICENTENARIO ESTACIÓN DEL TREN', 'C. Melchor Ocampo Poniente 3-C. SRJ. 76220. Zona Estación del Tren', 20.7327034, -100.4507894),
(206, 'PARQUE BICENTENARIO PABELLÓN COMEDOR GENERAL', 'C. Melchor Ocampo Poniente 3-C. SRJ. 76220. Zona Pabellón Comedor General_1', 20.7337066, -100.4497173),
(208, 'PARADA DE AUTOBUSES P. BICENTENARIO', 'C. Melchor Ocampo, Centro, SRJ. 76220. Frente a Parada de Camiones. Entre Benito Juárez e Independencia.', 20.7367320, -100.4478933),
(209, 'ESCUELA PRIMARIA BENITO JUÁREZ', 'C. Hidalgo Sur 20. Centro, SRJ: 76220. Entre Melchor Ocampo y Hermenegildo Galeana.', 20.7371264, -100.4468507),
(210, 'MERCADO SANTA ROSA_JOSEFA', 'C. Josefa Ortiz de Dominguez. Centro, SRJ. 76220. Entre Benito Juárez y Niños Héroes', 20.7445624, -100.4486014),
(211, 'MERCADO SANTA ROSA_NIÑOS HÉROES', 'C. Niños Héroes. Centro, SRJ. 76220. Entre 20 de Noviembre y Josefa Ortiz de Dominguez.', 20.7450508, -100.4478666),
(212, 'MERCADO SANTA ROSA_ 20 NOVIEMBRE', 'C. 20 de Noviembre. Centro, SRJ. 76220. Entre Benito Juárez y Niños Héroes', 20.7451957, -100.4483762),
(213, 'ESCUELA PRIMARIA LUIS M. VEGA', 'C. Independencia, Centro, SRJ. 76220. Frente a la Primaria Ing. Luis M. Vega. Entre Epigmenio González y 20 de Noviembre.', 20.7456687, -100.4462773),
(214, 'PARQUE CENTRAL', 'C. Independencia, Centro, SRJ. 76220. Frente al área de juegos infantil. Entre Cuauhtémoc y 20 de Noviembre.', 20.7467283, -100.4456546),
(215, 'PARADA DE AUTOBÚS', 'Av. Duraznos - Carr. 57. La Cruz, SRJ. 76220. En la parada de Autobuses. Entre Álamos y Fresnos.', 20.7404020, -100.4425381),
(217, 'CAMINO A LA SOLANA - PARADA DE AUTOBÚS', 'Camino a la Solana. Las Flores, SRJ. 76220. En la parada de autobuses frente a las Canchas de Fútbol. Entre Nogales y Jacarandas.', 20.7364558, -100.4413656),
(218, 'CAMINO A LA SOLANA ESQ. DURAZNOS', 'Camino a la Solana. Las Flores, SRJ. 76220. Esquina Av. Duraznos.', 20.7364934, -100.4426062),
(219, 'CASA EJIDAL LA SOLANA', 'C. Primavera. La Solana San Juan, SRJ. 76220. Entre El Rosal y San Juan Bautista.', 20.7459635, -100.3946210),
(220, 'IGLESIA LA SOLANA SAN JUAN', 'C. La Peña. La Solana San Juan, SRJ. 76230. Esquina Cto. Moispes Solana.', 20.7446475, -100.3944779),
(221, 'ESCUELA PRIMARIA AMÉRICAS UNIDAS_ENTRADA', 'C. Independencia. Montenegro. 76220. Frente Escuela Primaria Rural Américas Unidas. Esquina Ignacio Zaragoza.', 20.7631806, -100.4284624),
(222, 'ESCUELA PRIMARIA AMÉRICAS UNIDAS_INDEPENDENCIA', 'C. Independencia. Montenegro. 76220. A un costado del Kiosko. Esquina Ignacio Zaragoza.', 20.7630639, -100.4286106),
(223, 'CENTRO COMUNITARIO MONTENEGRO', 'C. Zaragoza. Montenegro. 76220. Frente a Hacienda de Montenegro. Entre Carr. Montenegro-Pinto e Independencia.', 20.7636552, -100.4275930),
(224, 'JARDÍN PRINCIPAL SANTA CATARINA_NIÑOS HÉROES', 'C. Niños Héroes. Pinto. 76223. En Jardín Principal Santa Catarina. Esquina 5 de Mayo.', 20.7764702, -100.4522640),
(225, 'JARDÍN PRINCIPAL SANTA CATARINA_5 DE MAYO', 'C. 5 de Mayo. Pinto. 76223. Entre Niños Héroes y Cjón. 5 de Mayo.', 20.7766980, -100.4520572),
(226, 'TELESECUNDARIA HERIBERTO FRIAS', 'C. Miguel Alemán Valdez. San Isidro Buenavista. 76220. Entre', 20.7864480, -100.4483640),
(227, 'PLAZA CENTRAL BUENAVISTA_REVOLUCIÓN', 'C. PI Revolución. Buenavista. 76225. En Jardín Buenavista. Entre Plaza e Independencia.', 20.8214067, -100.4691556),
(228, 'PLAZA CENTRAL BUENAVISTA_INDEPENDENCIA', 'C. Independencia. Buenavista. 76225. En Jardín Buenavista. Entre PI Revolución e Independencia.', 20.8212141, -100.4688339),
(229, 'PLAZA CENTRAL BUENAVISTA_PLAZA', 'C. Plaza. Buenavista. 76225. En Jardín Buenavista. Entre PI Revolución e Independencia.', 20.8209704, -100.4691930),
(230, 'CARRETERA 500_2', 'Carr. 500. Puerto de Aguirre. 76223. Frente a Ferremateriales. Entre Puerto Delaire y Carr. 57D.', 20.8131170, -100.4392391),
(231, 'PARQUE LA LAGARTIJA_ZONA CENTRO CULTURAL', 'Blvd. Universitario. Juriquilla. 76230. En Parque La Lagartija. Frente a Estacionamiento.', 20.7142550, -100.4457790),
(232, 'PARQUE LA LAGARTIJA_ZONA CENTRO ÁREA DE JUEGOS', 'Blvd. Universitario. Juriquilla. 76230. En Parque La Lagartija. Frenet a Zona de Juegos.', 20.7138940, -100.4459720),
(233, 'PARQUE LA LAGARTIJA_PARADA DE AUTOBÚS', 'Misión de San Francisco. Juriquilla. 76230. Esquina Blvd. Universitario.', 20.7131650, -100.4459630),
(234, 'PARQUE LA LAGARTIJA_ZONA ESTACIONAMIENTO', 'Misión de San Francisco. Juriquilla. 76230. Frente a estacionamiento.', 20.7133620, -100.4450280),
(235, 'PARQUE LA LAGARTIJA_CENTRO CULTURAL', 'Blvd. Universitario 321. Juriquilla. 76230. En Centro Cultural La LagartijaPiso 1.', 20.7146750, -100.4459410),
(237, 'SMA-E ZAPATA PARADA DE AUTOBÚS', 'Carr. Estatal Querétaro-San Miguel de Allende. Buenavista. 76225. En Parada de Autobuses. Esquina Calle Emiliano Zapata.', 20.8265730, -100.4684700);

-- 3) Delegación por geometría (delegación real donde cae la coordenada) --
SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED;
UPDATE wifi_puntos w
  LEFT JOIN delegaciones_geo dg
    ON ST_Contains(ST_GeomFromWKB(ST_AsWKB(dg.geom),0),
                   ST_GeomFromText(CONCAT('POINT(', w.lng, ' ', w.lat, ')'), 0))
  SET w.delegacion_geo = dg.nombre
  WHERE w.lat IS NOT NULL AND w.lng IS NOT NULL;
