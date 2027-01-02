<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Récipe {{ $prescription->prescription_code }} — {{ $record->mrn }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            color: #0f172a;
            margin: 0;
            padding: 24px;
            background: #f8fafc;
        }
        .sheet {
            max-width: 820px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 32px;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #299d8f;
            padding-bottom: 16px;
            margin-bottom: 20px;
        }
        .brand { font-size: 20px; font-weight: 700; color: #1b6f65; margin: 0; }
        .sub { font-size: 12px; color: #475569; margin: 4px 0 0; }
        .badge {
            display: inline-block;
            font-family: monospace;
            font-size: 12px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 6px;
            background: #e5f9f6;
            color: #1b6f65;
            border: 1px solid #a7e4dc;
        }
        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            background: #f1f5f9;
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
        }
        .label { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #64748b; margin-bottom: 2px; }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 16px 0 24px;
            font-size: 13px;
        }
        th, td {
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            padding: 10px 8px;
            vertical-align: top;
        }
        th {
            background: #f8fafc;
            font-size: 11px;
            text-transform: uppercase;
            color: #475569;
        }
        .instructions {
            border: 1px solid #cbd5e1;
            border-left: 4px solid #299d8f;
            padding: 12px 14px;
            border-radius: 6px;
            font-size: 13px;
            margin-bottom: 28px;
        }
        .footer {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            border-top: 1px solid #e2e8f0;
            padding-top: 20px;
            gap: 20px;
        }
        .signature { text-align: center; min-width: 220px; }
        .stamp { max-height: 76px; margin-bottom: 6px; }
        .sig-line { border-top: 1px solid #334155; padding-top: 6px; font-size: 13px; font-weight: 600; }
        .meta { font-size: 11px; color: #64748b; font-family: monospace; line-height: 1.6; }
        .print-actions { text-align: right; max-width: 820px; margin: 0 auto 12px; }
        .btn-print {
            background: #299d8f; color: #fff; border: 0; border-radius: 6px;
            padding: 10px 18px; font-size: 14px; font-weight: 600; cursor: pointer;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { border: 0; padding: 12px; border-radius: 0; }
            .print-actions { display: none; }
        }
    </style>
</head>
<body>
    <div class="print-actions">
        <button type="button" class="btn-print" onclick="window.print()">Imprimir / Guardar como PDF</button>
    </div>

    <div class="sheet">
        <header class="header">
            <div>
                <h1 class="brand">{{ config('app.name', 'MedicalApp') }}</h1>
                <p class="sub">Récipe Médico e Indicaciones Farmacológicas</p>
            </div>
            <div style="text-align: right">
                <span class="badge">{{ $prescription->prescription_code }}</span>
                <p class="sub">MRN: <strong>{{ $record->mrn }}</strong></p>
            </div>
        </header>

        <section class="grid">
            <div>
                <div class="label">Paciente</div>
                <strong>{{ $record->patient?->name ?? 'N/D' }}</strong>
            </div>
            <div>
                <div class="label">Documento / Edad</div>
                <span>
                    {{ $profile ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni) : 'N/D' }}
                    @if($profile?->birth_date) · {{ $profile->birth_date->age }} años @endif
                </span>
            </div>
            <div>
                <div class="label">Fecha de Emisión</div>
                <span>{{ $prescription->issued_at?->format('d/m/Y H:i') }}</span>
            </div>
            <div>
                <div class="label">Válido hasta</div>
                <span>{{ $prescription->valid_until?->format('d/m/Y') ?? 'Según indicación médica' }}</span>
            </div>
            @if($prescription->diagnosis_name || $prescription->diagnosis_code)
            <div style="grid-column: span 2">
                <div class="label">Diagnóstico ({{ $prescription->coding_system ?? 'ICD-11' }})</div>
                <span>{{ $prescription->diagnosis_code }} {{ $prescription->diagnosis_name }}</span>
            </div>
            @endif
        </section>

        @if(!empty($record->allergies))
        <div style="border: 1px solid #fecaca; background: #fef2f2; color: #991b1b; padding: 8px 12px; border-radius: 6px; font-size: 12px; margin-bottom: 16px;">
            <strong>Alergias registradas:</strong> {{ implode(', ', $record->allergies) }}
        </div>
        @endif

        <table>
            <thead>
                <tr>
                    <th>Medicamento / Principio Activo</th>
                    <th>Dosis / Vía</th>
                    <th>Frecuencia</th>
                    <th>Duración / Cant.</th>
                </tr>
            </thead>
            <tbody>
                @foreach($prescription->items as $item)
                <tr>
                    <td>
                        <strong>{{ $item->medication_name }}</strong>
                        @if($item->active_ingredient)<div class="sub">{{ $item->active_ingredient }}</div>@endif
                        @if($item->instructions)<div class="sub" style="color:#334155">{{ $item->instructions }}</div>@endif
                    </td>
                    <td>{{ $item->dosage }} @if($item->route)<div class="sub">{{ $item->route }}</div>@endif</td>
                    <td>{{ $item->frequency }}</td>
                    <td>
                        @if($item->duration_days) {{ $item->duration_days }} días @else — @endif
                        @if($item->quantity)<div class="sub">Cant: {{ $item->quantity }}</div>@endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>

        @if($prescription->general_instructions)
        <div class="instructions">
            <div class="label">Indicaciones Generales al Paciente</div>
            <div>{{ $prescription->general_instructions }}</div>
        </div>
        @endif

        <footer class="footer">
            <div class="meta">
                Estado: {{ strtoupper($prescription->status->label()) }}<br>
                Firmado: {{ $prescription->signed_at?->format('d/m/Y H:i:s') ?? 'Pendiente' }}<br>
                @if($prescription->signature_hash)
                    Hash SHA-256: {{ substr($prescription->signature_hash, 0, 24) }}…<br>
                @endif
                FHIR UUID: {{ $record->fhir_uuid }}
            </div>
            <div class="signature">
                @if($prescription->doctor?->stamp_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($prescription->doctor->stamp_path))
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($prescription->doctor->stamp_path) }}" alt="Sello médico" class="stamp">
                @endif
                <div class="sig-line">
                    {{ $prescription->doctor?->user?->name ?? $prescription->signedBy?->name ?? 'Médico Tratante' }}
                </div>
                <div class="sub">
                    {{ $prescription->specialty?->name ?? 'Medicina' }}
                    @if($prescription->doctor?->license_number) · MPPS {{ $prescription->doctor->license_number }} @endif
                </div>
            </div>
        </footer>
    </div>
</body>
</html>
