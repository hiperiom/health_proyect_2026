<?php

/**
 * Curated clinical WHO ICD-11 (MMS) dataset in Spanish covering high-frequency
 * diagnoses across primary care, emergencies, cardiology, endocrinology,
 * pulmonology, neurology, gastroenterology, pediatrics, dentistry, trauma,
 * and preventive medicine. Full ~17,000+ official MMS releases can be loaded
 * via `php artisan icd11:import` or via the official WHO `whoicd/icd-api`
 * Docker container.
 *
 * @var list<array{code: string, title: string, chapter_code: string, definition?: string, inclusions?: list<string>, exclusions?: list<string>, is_frequent?: bool}>
 */
return [
    // Capítulo 01: Enfermedades infecciosas o parasitarias
    ['code' => '1A00', 'title' => 'Cólera', 'chapter_code' => '01', 'definition' => 'Infección intestinal aguda causada por Vibrio cholerae productor de enterotoxina.'],
    ['code' => '1A40', 'title' => 'Gastroenteritis o colitis sin especificación de origen infeccioso', 'chapter_code' => '01', 'definition' => 'Inflamación aguda del tracto gastrointestinal manifestada con diarrea, náuseas o vómitos.', 'is_frequent' => true],
    ['code' => '1B10', 'title' => 'Tuberculosis del sistema respiratorio', 'chapter_code' => '01', 'definition' => 'Infección pulmonar o pleural causada por el complejo Mycobacterium tuberculosis.'],
    ['code' => '1C62', 'title' => 'Enfermedad por el virus de la inmunodeficiencia humana (VIH)', 'chapter_code' => '01'],
    ['code' => '1D2Z', 'title' => 'Dengue, sin especificación', 'chapter_code' => '01', 'definition' => 'Enfermedad viral febril aguda transmitida por mosquitos Aedes aegypti.', 'inclusions' => ['Fiebre del dengue', 'Dengue sin signos de alarma'], 'is_frequent' => true],
    ['code' => '1D20', 'title' => 'Dengue sin signos de alarma', 'chapter_code' => '01', 'is_frequent' => true],
    ['code' => '1D21', 'title' => 'Dengue con signos de alarma', 'chapter_code' => '01', 'definition' => 'Dengue con dolor abdominal intenso, vómitos persistentes, sangrado de mucosas o hemoconcentración.', 'is_frequent' => true],
    ['code' => '1E30', 'title' => 'Gripe debida a virus de la gripe estacional identificado', 'chapter_code' => '01', 'is_frequent' => true],
    ['code' => '1E90', 'title' => 'Varicela', 'chapter_code' => '01'],
    ['code' => '1F23', 'title' => 'Candidiasis', 'chapter_code' => '01', 'is_frequent' => true],
    ['code' => '1F40', 'title' => 'Paludismo debido a Plasmodium falciparum', 'chapter_code' => '01'],
    ['code' => '1G40', 'title' => 'Sepsis sin choque séptico', 'chapter_code' => '01', 'definition' => 'Disfunción orgánica potencialmente mortal causada por una respuesta desregulada del huésped a la infección.', 'is_frequent' => true],
    ['code' => '1G41', 'title' => 'Sepsis con choque séptico', 'chapter_code' => '01', 'definition' => 'Subconjunto de sepsis con anomalías circulatorias y metabólicas profundas asociadas a mayor mortalidad.'],

    // Capítulo 02: Neoplasias
    ['code' => '2B90', 'title' => 'Neoplasias malignas del colon', 'chapter_code' => '02'],
    ['code' => '2C25', 'title' => 'Neoplasias malignas de los bronquios o del pulmón', 'chapter_code' => '02'],
    ['code' => '2C6Z', 'title' => 'Neoplasias malignas de la mama, sin especificación', 'chapter_code' => '02'],
    ['code' => '2C82', 'title' => 'Neoplasias malignas de la próstata', 'chapter_code' => '02'],
    ['code' => '2E80', 'title' => 'Neoplasia lipomatosa benigna (Lipoma)', 'chapter_code' => '02'],

    // Capítulo 03: Sangre
    ['code' => '3A00', 'title' => 'Anemia ferropénica', 'chapter_code' => '03', 'definition' => 'Anemia microcítica hipocrómica causada por deficiencia de hierro.', 'is_frequent' => true],
    ['code' => '3A9Z', 'title' => 'Anemia, sin especificación', 'chapter_code' => '03', 'is_frequent' => true],
    ['code' => '3B64', 'title' => 'Trombocitopenia', 'chapter_code' => '03'],

    // Capítulo 04: Sistema inmunitario
    ['code' => '4A84', 'title' => 'Anafilaxia', 'chapter_code' => '04', 'definition' => 'Reacción de hipersensibilidad sistémica aguda y potencialmente mortal.', 'is_frequent' => true],
    ['code' => '4A85', 'title' => 'Trastornos alérgicos o de hipersensibilidad complejos', 'chapter_code' => '04'],

    // Capítulo 05: Endocrinas, nutricionales o metabólicas
    ['code' => '5A00', 'title' => 'Hipotiroidismo', 'chapter_code' => '05', 'definition' => 'Síndrome clínico resultante de la deficiencia de hormonas tiroideas.', 'is_frequent' => true],
    ['code' => '5A02', 'title' => 'Tirotoxicosis (Hipertiroidismo)', 'chapter_code' => '05'],
    ['code' => '5A10', 'title' => 'Diabetes mellitus tipo 1', 'chapter_code' => '05', 'is_frequent' => true],
    ['code' => '5A11', 'title' => 'Diabetes mellitus tipo 2', 'chapter_code' => '05', 'definition' => 'Hiperglucemia crónica por resistencia a la insulina y defecto progresivo de secreción insulínica.', 'inclusions' => ['Diabetes del adulto', 'Diabetes no insulinodependiente'], 'exclusions' => ['Diabetes gestacional (JA63)'], 'is_frequent' => true],
    ['code' => '5A21', 'title' => 'Hipoglucemia en el contexto de la diabetes', 'chapter_code' => '05', 'is_frequent' => true],
    ['code' => '5B81', 'title' => 'Obesidad', 'chapter_code' => '05', 'definition' => 'Enfermedad crónica compleja definida por adiposidad excesiva (IMC ≥ 30 kg/m² en adultos).', 'is_frequent' => true],
    ['code' => '5C70', 'title' => 'Depleción de volumen (Deshidratación)', 'chapter_code' => '05', 'is_frequent' => true],
    ['code' => '5C80', 'title' => 'Hiperlipoproteinemia (Dislipidemia)', 'chapter_code' => '05', 'definition' => 'Elevación anormal de colesterol total, LDL o triglicéridos en sangre.', 'inclusions' => ['Hipercolesterolemia', 'Dislipidemia mixta'], 'is_frequent' => true],

    // Capítulo 06: Trastornos mentales
    ['code' => '6A70', 'title' => 'Trastorno depresivo, episodio único', 'chapter_code' => '06', 'is_frequent' => true],
    ['code' => '6B00', 'title' => 'Trastorno de ansiedad generalizada', 'chapter_code' => '06', 'definition' => 'Ansiedad y preocupación excesivas y persistentes difíciles de controlar.', 'is_frequent' => true],
    ['code' => '6B01', 'title' => 'Trastorno de pánico', 'chapter_code' => '06'],
    ['code' => '6B43', 'title' => 'Trastorno de adaptación', 'chapter_code' => '06'],

    // Capítulo 07: Sueño y vigilia
    ['code' => '7A00', 'title' => 'Insomnio crónico', 'chapter_code' => '07', 'is_frequent' => true],
    ['code' => '7A41', 'title' => 'Apnea obstructiva del sueño', 'chapter_code' => '07'],

    // Capítulo 08: Sistema nervioso
    ['code' => '8A60', 'title' => 'Epilepsia debida a causas estructurales o metabólicas', 'chapter_code' => '08'],
    ['code' => '8A80', 'title' => 'Migraña', 'chapter_code' => '08', 'definition' => 'Cefalea primaria recurrente habitualmente unilateral, pulsátil y asociada a fotofobia o náuseas.', 'is_frequent' => true],
    ['code' => '8A81', 'title' => 'Cefalea de tipo tensional', 'chapter_code' => '08', 'is_frequent' => true],
    ['code' => '8B11', 'title' => 'Accidente cerebrovascular isquémico cerebral', 'chapter_code' => '08', 'definition' => 'Disfunción neurológica aguda causada por infarto cerebral focal.', 'is_frequent' => true],
    ['code' => '8B20', 'title' => 'Accidente cerebrovascular sin especificación si isquémico o hemorrágico', 'chapter_code' => '08'],
    ['code' => '8C10', 'title' => 'Mononeuropatías de extremidad superior (Síndrome del túnel carpiano)', 'chapter_code' => '08'],

    // Capítulo 09: Sistema visual
    ['code' => '9A60', 'title' => 'Conjuntivitis', 'chapter_code' => '09', 'is_frequent' => true],
    ['code' => '9B10', 'title' => 'Catarata', 'chapter_code' => '09'],
    ['code' => '9C61', 'title' => 'Glaucoma', 'chapter_code' => '09'],
    ['code' => '9D00', 'title' => 'Trastornos de la refracción', 'chapter_code' => '09'],

    // Capítulo 10: Oído
    ['code' => 'AA00', 'title' => 'Otitis externa infecciosa', 'chapter_code' => '10', 'is_frequent' => true],
    ['code' => 'AB00', 'title' => 'Otitis media aguda', 'chapter_code' => '10', 'definition' => 'Inflamación aguda del oído medio de inicio rápido con otalgia y fiebre.', 'is_frequent' => true],
    ['code' => 'AB31', 'title' => 'Síndrome vestibular episódico (Vértigo posicional paroxístico benigno)', 'chapter_code' => '10', 'is_frequent' => true],

    // Capítulo 11: Sistema circulatorio
    ['code' => 'BA00', 'title' => 'Hipertensión esencial', 'chapter_code' => '11', 'definition' => 'Elevación persistente de la presión arterial sistémica sin causa secundaria identificable.', 'inclusions' => ['Hipertensión arterial primaria', 'Urgencia hipertensiva'], 'exclusions' => ['Hipertensión gestacional (JA20)'], 'is_frequent' => true],
    ['code' => 'BA01', 'title' => 'Enfermedad cardíaca hipertensiva', 'chapter_code' => '11'],
    ['code' => 'BA40', 'title' => 'Angina de pecho', 'chapter_code' => '11', 'is_frequent' => true],
    ['code' => 'BA41', 'title' => 'Infarto agudo de miocardio', 'chapter_code' => '11', 'definition' => 'Necrosis miocárdica aguda secundaria a isquemia coronaria prolongada.', 'is_frequent' => true],
    ['code' => 'BC81', 'title' => 'Taquiarritmia supraventricular (Fibrilación auricular / TSV)', 'chapter_code' => '11', 'is_frequent' => true],
    ['code' => 'BD10', 'title' => 'Insuficiencia cardíaca congestiva', 'chapter_code' => '11', 'definition' => 'Síndrome clínico complejo por alteración estructural o funcional del llenado o eyección ventricular.', 'is_frequent' => true],
    ['code' => 'BD71', 'title' => 'Trombosis venosa profunda', 'chapter_code' => '11'],
    ['code' => 'BD74', 'title' => 'Insuficiencia venosa periférica crónica', 'chapter_code' => '11'],

    // Capítulo 12: Sistema respiratorio
    ['code' => 'CA00', 'title' => 'Nasofaringitis aguda (Resfriado común)', 'chapter_code' => '12', 'is_frequent' => true],
    ['code' => 'CA01', 'title' => 'Sinusitis aguda', 'chapter_code' => '12', 'is_frequent' => true],
    ['code' => 'CA02', 'title' => 'Faringitis aguda', 'chapter_code' => '12', 'is_frequent' => true],
    ['code' => 'CA03', 'title' => 'Amigdalitis aguda', 'chapter_code' => '12', 'is_frequent' => true],
    ['code' => 'CA08', 'title' => 'Rinitis alérgica o vasomotora', 'chapter_code' => '12', 'is_frequent' => true],
    ['code' => 'CA22', 'title' => 'Enfermedad pulmonar obstructiva crónica (EPOC)', 'chapter_code' => '12', 'is_frequent' => true],
    ['code' => 'CA23', 'title' => 'Asma', 'chapter_code' => '12', 'definition' => 'Enfermedad inflamatoria crónica de las vías respiratorias con hiperreactividad bronquial y obstrucción reversible.', 'inclusions' => ['Asma alérgica', 'Crisis asmática'], 'is_frequent' => true],
    ['code' => 'CA40', 'title' => 'Neumonía', 'chapter_code' => '12', 'definition' => 'Infección aguda del parénquima pulmonar con consolidación alveolar o intersticial.', 'is_frequent' => true],
    ['code' => 'CA42', 'title' => 'Bronquitis aguda', 'chapter_code' => '12', 'is_frequent' => true],

    // Capítulo 13: Sistema digestivo (incluye odontología DA08/DA09!)
    ['code' => 'DA08', 'title' => 'Caries dental', 'chapter_code' => '13', 'definition' => 'Desmineralización y destrucción localizada de los tejidos duros del diente por biopelícula bacteriana.', 'is_frequent' => true],
    ['code' => 'DA09', 'title' => 'Enfermedades de la pulpa o de los tejidos periapicales (Pulpitis)', 'chapter_code' => '13', 'inclusions' => ['Pulpitis irreversible', 'Absceso periapical'], 'is_frequent' => true],
    ['code' => 'DA0B', 'title' => 'Gingivitis y enfermedades periodontales', 'chapter_code' => '13', 'is_frequent' => true],
    ['code' => 'DA22', 'title' => 'Enfermedad por reflujo gastroesofágico (ERGE)', 'chapter_code' => '13', 'is_frequent' => true],
    ['code' => 'DA42', 'title' => 'Gastritis', 'chapter_code' => '13', 'is_frequent' => true],
    ['code' => 'DB10', 'title' => 'Apendicitis', 'chapter_code' => '13', 'definition' => 'Inflamación aguda del apéndice cecal, causa frecuente de abdomen agudo quirúrgico.', 'is_frequent' => true],
    ['code' => 'DC11', 'title' => 'Colelitiasis', 'chapter_code' => '13', 'is_frequent' => true],
    ['code' => 'DC12', 'title' => 'Colecistitis aguda', 'chapter_code' => '13'],
    ['code' => 'DD91', 'title' => 'Síndrome del intestino irritable', 'chapter_code' => '13', 'is_frequent' => true],

    // Capítulo 14: Piel
    ['code' => 'EA80', 'title' => 'Eccema atópico (Dermatitis atópica)', 'chapter_code' => '14', 'is_frequent' => true],
    ['code' => 'EA90', 'title' => 'Psoriasis', 'chapter_code' => '14'],
    ['code' => 'EB00', 'title' => 'Urticaria espontánea', 'chapter_code' => '14', 'is_frequent' => true],
    ['code' => 'ED80', 'title' => 'Acné', 'chapter_code' => '14', 'is_frequent' => true],
    ['code' => '1B70', 'title' => 'Celulitis bacteriana', 'chapter_code' => '01', 'is_frequent' => true],

    // Capítulo 15: Musculoesquelético
    ['code' => 'FA00', 'title' => 'Osteoartritis de la cadera', 'chapter_code' => '15'],
    ['code' => 'FA01', 'title' => 'Osteoartritis de la rodilla (Gonartrosis)', 'chapter_code' => '15', 'is_frequent' => true],
    ['code' => 'FA20', 'title' => 'Artritis reumatoide', 'chapter_code' => '15'],
    ['code' => 'ME84', 'title' => 'Dolor de columna vertebral (Lumbalgia / Cervicalgia)', 'chapter_code' => '21', 'inclusions' => ['Lumbalgia mecánica', 'Dolor lumbar bajo'], 'is_frequent' => true],
    ['code' => 'FB53', 'title' => 'Lesiones del hombro (Tendinopatía del manguito rotador)', 'chapter_code' => '15', 'is_frequent' => true],

    // Capítulo 16: Genitourinario
    ['code' => 'GB60', 'title' => 'Lesión renal aguda', 'chapter_code' => '16'],
    ['code' => 'GB61', 'title' => 'Enfermedad renal crónica', 'chapter_code' => '16', 'definition' => 'Anomalías de estructura o función renal presentes durante > 3 meses con implicaciones para la salud.', 'is_frequent' => true],
    ['code' => 'GB70', 'title' => 'Cálculo del tracto urinario superior (Litiasis renal / Cólico nefrítico)', 'chapter_code' => '16', 'is_frequent' => true],
    ['code' => 'GC00', 'title' => 'Cistitis (Infección urinaria baja)', 'chapter_code' => '16', 'is_frequent' => true],
    ['code' => 'GC08', 'title' => 'Infección de las vías urinarias, localización no especificada', 'chapter_code' => '16', 'is_frequent' => true],
    ['code' => 'GA90', 'title' => 'Hiperplasia de la próstata', 'chapter_code' => '16'],

    // Capítulo 18: Embarazo, parto o puerperio
    ['code' => 'JA20', 'title' => 'Hipertensión preexistente que complica el embarazo', 'chapter_code' => '18'],
    ['code' => 'JA24', 'title' => 'Preeclampsia', 'chapter_code' => '18'],
    ['code' => 'JA63', 'title' => 'Diabetes mellitus en el embarazo (Diabetes gestacional)', 'chapter_code' => '18'],
    ['code' => 'QA41', 'title' => 'Estado de embarazo (Control prenatal de rutina)', 'chapter_code' => '24', 'is_frequent' => true],

    // Capítulo 21: Síntomas y signos
    ['code' => 'MD11', 'title' => 'Síntomas o signos relativos a la respiración (Disnea)', 'chapter_code' => '21', 'is_frequent' => true],
    ['code' => 'MD12', 'title' => 'Tos', 'chapter_code' => '21', 'is_frequent' => true],
    ['code' => 'MD30', 'title' => 'Dolor torácico', 'chapter_code' => '21', 'definition' => 'Sensación dolorosa localizada en el tórax que requiere descartar etiología coronaria o pulmonar.', 'is_frequent' => true],
    ['code' => 'MD81', 'title' => 'Dolor abdominal o pélvico', 'chapter_code' => '21', 'is_frequent' => true],
    ['code' => 'MG26', 'title' => 'Fiebre de origen desconocido', 'chapter_code' => '21', 'is_frequent' => true],
    ['code' => 'MG30', 'title' => 'Dolor crónico', 'chapter_code' => '21'],
    ['code' => 'MB48', 'title' => 'Mareo y aturdimiento', 'chapter_code' => '21', 'is_frequent' => true],

    // Capítulo 22: Traumatismos e intoxicaciones
    ['code' => 'NA07', 'title' => 'Traumatismo intracraneal (Conmoción cerebral)', 'chapter_code' => '22', 'is_frequent' => true],
    ['code' => 'NC32', 'title' => 'Fractura del antebrazo (Radio / Cúbito)', 'chapter_code' => '22'],
    ['code' => 'NC72', 'title' => 'Fractura del fémur', 'chapter_code' => '22'],
    ['code' => 'ND14', 'title' => 'Esguince o distensión del tobillo', 'chapter_code' => '22', 'is_frequent' => true],
    ['code' => 'NE00', 'title' => 'Quemadura de la superficie corporal', 'chapter_code' => '22'],

    // Capítulo 24: Factores que influyen en el estado de salud
    ['code' => 'QA00', 'title' => 'Examen general de personas sin quejas o diagnóstico informado (Chequeo preventivo)', 'chapter_code' => '24', 'is_frequent' => true],
    ['code' => 'QC00', 'title' => 'Necesidad de inmunización contra enfermedades infecciosas (Vacunación)', 'chapter_code' => '24', 'is_frequent' => true],

    // Capítulo 25: Códigos para propósitos especiales
    ['code' => 'RA01', 'title' => 'COVID-19 (Enfermedad por SARS-CoV-2)', 'chapter_code' => '25', 'is_frequent' => true],
];
