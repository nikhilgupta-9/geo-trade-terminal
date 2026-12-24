-- 0005: Tariff master for all 98 chapters of the Customs Tariff of India.
--
-- Adds what the full CBIC tariff import (jobs/import_cbic_tariff.php)
-- needs: a chapter/section master, a unit and full description path on
-- hs_codes, the raw rate text and rate kind on duty_rates (CBIC rates
-- are not always a plain percentage: "Free", "Rs. 30 per kg", or
-- "20% or Rs. 30 per kg, whichever is higher"), and an audit log of
-- every import run so each rate can be traced back to its source file.
--
-- igst_rate becomes nullable: IGST is not part of the Customs Tariff
-- schedule (it comes from the IGST rate notification), so a freshly
-- imported tariff line has no verified IGST until the IGST file is
-- loaded. The calculator shows such lines as "IGST not verified".
--
-- Safe to re-run: ADD COLUMN duplicates (1060) and duplicate keys (1061)
-- are ignored by includes/migrate.php, and every INSERT is idempotent.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS hs_sections (
    section_no      TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    roman           VARCHAR(6)   NOT NULL,
    title           VARCHAR(400) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hs_chapters (
    chapter         TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    section_no      TINYINT UNSIGNED NOT NULL,
    title           VARCHAR(500) NOT NULL,
    is_reserved     TINYINT(1)   NOT NULL DEFAULT 0,
    CONSTRAINT fk_chapter_section FOREIGN KEY (section_no) REFERENCES hs_sections(section_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tariff_imports (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_label    VARCHAR(120) NOT NULL COMMENT 'e.g. CBIC Customs Tariff 2026-27',
    source_url      VARCHAR(500) NULL,
    source_date     DATE         NULL COMMENT 'date the tariff is updated to, as printed by CBIC',
    file_name       VARCHAR(255) NOT NULL,
    file_sha256     CHAR(64)     NOT NULL,
    chapter         TINYINT UNSIGNED NULL,
    lines_parsed    INT UNSIGNED NOT NULL DEFAULT 0,
    lines_inserted  INT UNSIGNED NOT NULL DEFAULT 0,
    lines_changed   INT UNSIGNED NOT NULL DEFAULT 0,
    lines_unchanged INT UNSIGNED NOT NULL DEFAULT 0,
    warnings_json   JSON         NULL,
    status          ENUM('dry_run','applied','failed') NOT NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_import_chapter (chapter),
    INDEX idx_import_sha (file_sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE hs_codes ADD COLUMN heading CHAR(4) NULL AFTER chapter;
ALTER TABLE hs_codes ADD COLUMN unit VARCHAR(30) NULL AFTER description;
ALTER TABLE hs_codes ADD COLUMN description_path VARCHAR(1500) NULL AFTER unit;
ALTER TABLE hs_codes ADD COLUMN source VARCHAR(20) NOT NULL DEFAULT 'seed' AFTER description_path;
ALTER TABLE hs_codes MODIFY description VARCHAR(1000) NOT NULL;
ALTER TABLE hs_codes ADD INDEX idx_hs_heading (heading);

ALTER TABLE duty_rates MODIFY igst_rate DECIMAL(6,3) NULL;
ALTER TABLE duty_rates ADD COLUMN igst_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER igst_rate;
ALTER TABLE duty_rates ADD COLUMN bcd_rate_text VARCHAR(200) NULL AFTER bcd_rate;
ALTER TABLE duty_rates ADD COLUMN bcd_rate_kind ENUM('ad_valorem','free','specific','compound') NOT NULL DEFAULT 'ad_valorem' AFTER bcd_rate_text;
ALTER TABLE duty_rates ADD COLUMN bcd_pref_rate_text VARCHAR(200) NULL AFTER bcd_rate_kind;
ALTER TABLE duty_rates ADD COLUMN tariff_import_id INT UNSIGNED NULL AFTER gazette_notification_id;
ALTER TABLE duty_rates ADD INDEX idx_duty_status_hs (hs_code_id, status);

-- The four 2026 sample rows from 0002 were entered by hand with an IGST
-- that nobody checked; keep them, but say so.
UPDATE duty_rates SET igst_verified = 0 WHERE tariff_import_id IS NULL;

-- ------------------------------------------------------------------
-- Sections and chapters of the First Schedule to the Customs Tariff
-- Act, 1975 (HS 2022 nomenclature). Chapter 77 is reserved in the HS;
-- Chapter 98 is India-specific (project imports, baggage, etc.).
-- ------------------------------------------------------------------
INSERT INTO hs_sections (section_no, roman, title) VALUES
(1,'I','Live animals; animal products'),
(2,'II','Vegetable products'),
(3,'III','Animal, vegetable or microbial fats and oils and their cleavage products; prepared edible fats; animal or vegetable waxes'),
(4,'IV','Prepared foodstuffs; beverages, spirits and vinegar; tobacco and manufactured tobacco substitutes'),
(5,'V','Mineral products'),
(6,'VI','Products of the chemical or allied industries'),
(7,'VII','Plastics and articles thereof; rubber and articles thereof'),
(8,'VIII','Raw hides and skins, leather, furskins and articles thereof; saddlery and harness; travel goods, handbags and similar containers'),
(9,'IX','Wood and articles of wood; cork; manufactures of straw; basketware and wickerwork'),
(10,'X','Pulp of wood; recovered paper or paperboard; paper and paperboard and articles thereof'),
(11,'XI','Textiles and textile articles'),
(12,'XII','Footwear, headgear, umbrellas, walking-sticks, whips; prepared feathers; artificial flowers; articles of human hair'),
(13,'XIII','Articles of stone, plaster, cement, asbestos, mica or similar materials; ceramic products; glass and glassware'),
(14,'XIV','Natural or cultured pearls, precious or semi-precious stones, precious metals and articles thereof; imitation jewellery; coin'),
(15,'XV','Base metals and articles of base metal'),
(16,'XVI','Machinery and mechanical appliances; electrical equipment; parts thereof; sound and television recorders and reproducers'),
(17,'XVII','Vehicles, aircraft, vessels and associated transport equipment'),
(18,'XVIII','Optical, photographic, measuring, medical or surgical instruments; clocks and watches; musical instruments'),
(19,'XIX','Arms and ammunition; parts and accessories thereof'),
(20,'XX','Miscellaneous manufactured articles'),
(21,'XXI','Works of art, collectors'' pieces and antiques; project imports and special classification provisions')
ON DUPLICATE KEY UPDATE title = VALUES(title), roman = VALUES(roman);

INSERT INTO hs_chapters (chapter, section_no, title, is_reserved) VALUES
(1,1,'Live animals',0),
(2,1,'Meat and edible meat offal',0),
(3,1,'Fish and crustaceans, molluscs and other aquatic invertebrates',0),
(4,1,'Dairy produce; birds'' eggs; natural honey; edible products of animal origin, not elsewhere specified or included',0),
(5,1,'Products of animal origin, not elsewhere specified or included',0),
(6,2,'Live trees and other plants; bulbs, roots and the like; cut flowers and ornamental foliage',0),
(7,2,'Edible vegetables and certain roots and tubers',0),
(8,2,'Edible fruit and nuts; peel of citrus fruit or melons',0),
(9,2,'Coffee, tea, mate and spices',0),
(10,2,'Cereals',0),
(11,2,'Products of the milling industry; malt; starches; inulin; wheat gluten',0),
(12,2,'Oil seeds and oleaginous fruits; miscellaneous grains, seeds and fruit; industrial or medicinal plants; straw and fodder',0),
(13,2,'Lac; gums, resins and other vegetable saps and extracts',0),
(14,2,'Vegetable plaiting materials; vegetable products not elsewhere specified or included',0),
(15,3,'Animal, vegetable or microbial fats and oils and their cleavage products; prepared edible fats; animal or vegetable waxes',0),
(16,4,'Preparations of meat, of fish, of crustaceans, molluscs or other aquatic invertebrates, or of insects',0),
(17,4,'Sugars and sugar confectionery',0),
(18,4,'Cocoa and cocoa preparations',0),
(19,4,'Preparations of cereals, flour, starch or milk; pastrycooks'' products',0),
(20,4,'Preparations of vegetables, fruit, nuts or other parts of plants',0),
(21,4,'Miscellaneous edible preparations',0),
(22,4,'Beverages, spirits and vinegar',0),
(23,4,'Residues and waste from the food industries; prepared animal fodder',0),
(24,4,'Tobacco and manufactured tobacco substitutes; nicotine products for inhalation without combustion; other nicotine products',0),
(25,5,'Salt; sulphur; earths and stone; plastering materials, lime and cement',0),
(26,5,'Ores, slag and ash',0),
(27,5,'Mineral fuels, mineral oils and products of their distillation; bituminous substances; mineral waxes',0),
(28,6,'Inorganic chemicals; organic or inorganic compounds of precious metals, of rare-earth metals, of radioactive elements or of isotopes',0),
(29,6,'Organic chemicals',0),
(30,6,'Pharmaceutical products',0),
(31,6,'Fertilisers',0),
(32,6,'Tanning or dyeing extracts; dyes, pigments and other colouring matter; paints and varnishes; putty and other mastics; inks',0),
(33,6,'Essential oils and resinoids; perfumery, cosmetic or toilet preparations',0),
(34,6,'Soap, organic surface-active agents, washing and lubricating preparations, waxes, polishing preparations, candles, modelling pastes and dental preparations',0),
(35,6,'Albuminoidal substances; modified starches; glues; enzymes',0),
(36,6,'Explosives; pyrotechnic products; matches; pyrophoric alloys; certain combustible preparations',0),
(37,6,'Photographic or cinematographic goods',0),
(38,6,'Miscellaneous chemical products',0),
(39,7,'Plastics and articles thereof',0),
(40,7,'Rubber and articles thereof',0),
(41,8,'Raw hides and skins (other than furskins) and leather',0),
(42,8,'Articles of leather; saddlery and harness; travel goods, handbags and similar containers; articles of animal gut',0),
(43,8,'Furskins and artificial fur; manufactures thereof',0),
(44,9,'Wood and articles of wood; wood charcoal',0),
(45,9,'Cork and articles of cork',0),
(46,9,'Manufactures of straw, of esparto or of other plaiting materials; basketware and wickerwork',0),
(47,10,'Pulp of wood or of other fibrous cellulosic material; recovered (waste and scrap) paper or paperboard',0),
(48,10,'Paper and paperboard; articles of paper pulp, of paper or of paperboard',0),
(49,10,'Printed books, newspapers, pictures and other products of the printing industry; manuscripts, typescripts and plans',0),
(50,11,'Silk',0),
(51,11,'Wool, fine or coarse animal hair; horsehair yarn and woven fabric',0),
(52,11,'Cotton',0),
(53,11,'Other vegetable textile fibres; paper yarn and woven fabrics of paper yarn',0),
(54,11,'Man-made filaments; strip and the like of man-made textile materials',0),
(55,11,'Man-made staple fibres',0),
(56,11,'Wadding, felt and nonwovens; special yarns; twine, cordage, ropes and cables and articles thereof',0),
(57,11,'Carpets and other textile floor coverings',0),
(58,11,'Special woven fabrics; tufted textile fabrics; lace; tapestries; trimmings; embroidery',0),
(59,11,'Impregnated, coated, covered or laminated textile fabrics; textile articles of a kind suitable for industrial use',0),
(60,11,'Knitted or crocheted fabrics',0),
(61,11,'Articles of apparel and clothing accessories, knitted or crocheted',0),
(62,11,'Articles of apparel and clothing accessories, not knitted or crocheted',0),
(63,11,'Other made up textile articles; sets; worn clothing and worn textile articles; rags',0),
(64,12,'Footwear, gaiters and the like; parts of such articles',0),
(65,12,'Headgear and parts thereof',0),
(66,12,'Umbrellas, sun umbrellas, walking-sticks, seat-sticks, whips, riding-crops and parts thereof',0),
(67,12,'Prepared feathers and down and articles thereof; artificial flowers; articles of human hair',0),
(68,13,'Articles of stone, plaster, cement, asbestos, mica or similar materials',0),
(69,13,'Ceramic products',0),
(70,13,'Glass and glassware',0),
(71,14,'Natural or cultured pearls, precious or semi-precious stones, precious metals, metals clad with precious metal, and articles thereof; imitation jewellery; coin',0),
(72,15,'Iron and steel',0),
(73,15,'Articles of iron or steel',0),
(74,15,'Copper and articles thereof',0),
(75,15,'Nickel and articles thereof',0),
(76,15,'Aluminium and articles thereof',0),
(77,15,'(Reserved for possible future use in the Harmonized System)',1),
(78,15,'Lead and articles thereof',0),
(79,15,'Zinc and articles thereof',0),
(80,15,'Tin and articles thereof',0),
(81,15,'Other base metals; cermets; articles thereof',0),
(82,15,'Tools, implements, cutlery, spoons and forks, of base metal; parts thereof of base metal',0),
(83,15,'Miscellaneous articles of base metal',0),
(84,16,'Nuclear reactors, boilers, machinery and mechanical appliances; parts thereof',0),
(85,16,'Electrical machinery and equipment and parts thereof; sound and television recorders and reproducers, and parts and accessories of such articles',0),
(86,17,'Railway or tramway locomotives, rolling-stock and parts thereof; track fixtures and fittings; traffic signalling equipment',0),
(87,17,'Vehicles other than railway or tramway rolling-stock, and parts and accessories thereof',0),
(88,17,'Aircraft, spacecraft, and parts thereof',0),
(89,17,'Ships, boats and floating structures',0),
(90,18,'Optical, photographic, cinematographic, measuring, checking, precision, medical or surgical instruments and apparatus; parts and accessories thereof',0),
(91,18,'Clocks and watches and parts thereof',0),
(92,18,'Musical instruments; parts and accessories of such articles',0),
(93,19,'Arms and ammunition; parts and accessories thereof',0),
(94,20,'Furniture; bedding, mattresses, cushions; luminaires and lighting fittings n.e.s.; illuminated signs and name-plates; prefabricated buildings',0),
(95,20,'Toys, games and sports requisites; parts and accessories thereof',0),
(96,20,'Miscellaneous manufactured articles',0),
(97,21,'Works of art, collectors'' pieces and antiques',0),
(98,21,'Project imports; laboratory chemicals; passengers'' baggage; personal importations by air or post; ship stores',0)
ON DUPLICATE KEY UPDATE title = VALUES(title), section_no = VALUES(section_no), is_reserved = VALUES(is_reserved);

UPDATE hs_codes SET heading = LEFT(code_normalized, 4) WHERE heading IS NULL;
