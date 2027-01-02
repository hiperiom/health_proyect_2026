<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Resumen Clínico {{ $selectedRecord['mrn'] ?? 'HCE' }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; color: #0f172a; margin: 0; padding: 24px; background: #f8fafc; }
        .sheet { max-width: 900px; margin: 0 auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 10px; padding: 32px; }
        .header { display: flex; justify-content: space-between; border-bottom: 2px solid #299d8f; padding-bottom: 14px; margin-bottom: 18px; }
        .brand { font-size: 20px; font-weight: 700; color: #1b6f65; margin: 0; }
        .sub { font-size: 12px; color: #475569; margin: 4px 0 0; }
        .badge { display: inline-block; font-family: monospace; font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 6px; background: #e5f9f6; color: #1b6f65; border: 1px solid #a7e4dc; }
        .alert { border: 1px solid #fecaca; background: #fef2f2; color: #991b1b; padding: 10px 14px; border-radius: 8px; font-size: 13px; margin-bottom: 18px; }
        .event { border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; margin-bottom: 12px; page-break-inside: avoid; }
        .event-head { display: flex; justify-content: space-between; gap: 12px; font-size: 12px; color: #475569; margin-bottom: 4px; }
        .event-title { font-size: 14px; font-weight: 700; color: #0f172a; margin: 0 0 6px; }
        .event-body { font-size: 12.5px; color: #334155; line-height: 1.5; }
        .print-actions { text-align: right; max-width: 900px; margin: 0 auto 12px; }
        .btn-print { background: #299d8f; color: #fff; border: 0; border-radius: 6px; padding: 10px 18px; font-size: 14px; font-weight: 600; cursor: pointer; }
        @media print {
            body { background: #fff; padding: 0; }
            .sheet { border: 0; padding: 12px; }
            .print-actions { display: none; }
        }
    </style>
</head>
<body>
    <div class="print-actions">
        <button type="button" class="btn-print" onclick="window.print()">Imprimir / Guardar Resumen PDF</button>
    </div>

    <div class="sheet">
        <header class="header">
            <div>
                <h1 class="brand">{{ config('app.name', 'MedicalApp') }}</h1>
                <p class="sub">Resumen Longitudinal de Historia Clínica Electrónica</p>
            </div>
            <div style="text-align: right">
                <span class="badge">{{ $selectedRecord['mrn'] ?? 'N/D' }}</span>
                <p class="sub">Generado: {{ now()->format('d/m/Y H:i') }}</p>
            </div>
        </header>

        @if($selectedRecord)
            <div style="margin-bottom: 16px; font-size: 13px;">
                <strong>{{ $selectedRecord['patient']['name'] }}</strong>
                · {{ $selectedRecord['patient']['dni'] ?? 'Sin DNI' }}
                · Grupo: <strong>{{ $selectedRecord['blood_type'] ?? 'N/D' }}</strong>
            </div>

            @if(!empty($selectedRecord['allergies']))
                <div class="alert">
                    <strong>Alergias / Reacciones Adversas:</strong> {{ implode(', ', $selectedRecord['allergies']) }}
                </div>
            @endif

            <h2 style="font-size: 14px; text-transform: uppercase; letter-spacing: .04em; color: #475569; margin: 20px 0 12px;">
                Eventos de la Línea de Tiempo ({{ count($events) }})
            </h2>

            @foreach($events as $event)
                <article class="event">
                    <div class="event-head">
                        <span><strong>{{ $event['category_label'] }}</strong> · {{ $event['code'] }} · {{ $event['status_label'] }}</span>
                        <span>{{ $event['date_key'] }} {{ $event['time_label'] }}</span>
                    </div>
                    <h3 class="event-title">{{ $event['title'] }}</h3>
                    <div class="event-body">
                        @if($event['subtitle'])<div>{{ $event['subtitle'] }}</div>@endif
                        @if(!empty($event['payload']['assessment']))<div><strong>Evaluación:</strong> {{ strip_tags($event['payload']['assessment']) }}</div>@endif
                        @if(!empty($event['payload']['plan']))<div><strong>Plan:</strong> {{ strip_tags($event['payload']['plan']) }}</div>@endif
                        @if(!empty($event['payload']['result_summary']))<div><strong>Resultado:</strong> {{ strip_tags($event['payload']['result_summary']) }}</div>@endif
                        @if(!empty($event['payload']['description']))<div>{{ strip_tags($event['payload']['description']) }}</div>@endif
                        @if(!empty($event['signature_hash_short']))
                            <div style="font-family: monospace; font-size: 10.5px; color: #64748b; margin-top: 6px;">
                                Firmado por {{ $event['signed_by_name'] ?? $event['author_name'] ?? 'N/D' }} · SHA-256: {{ $event['signature_hash_short'] }}…
                            </div>
                        @endif
                    </div>
                </article>
            @endforeach
        @endif
    </div>
</body>
</html>
