<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Notificación SMS - {{ $campaign->title }}</title>
    <style>
        @page {
            margin: 18px 22px;
        }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 9.5px;
            color: #1e293b;
            line-height: 1.35;
        }
        .header {
            border-bottom: 2px solid #0f2952;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .title {
            font-size: 14px;
            font-weight: bold;
            color: #0f2952;
            margin: 0 0 2px 0;
        }
        .subtitle {
            font-size: 9.5px;
            color: #475569;
            margin: 0;
        }
        .meta-box {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 8px 10px;
            margin-bottom: 12px;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
        }
        .meta-table td {
            padding: 2px 6px;
            vertical-align: top;
            font-size: 9px;
        }
        .meta-label {
            font-weight: bold;
            color: #334155;
            text-transform: uppercase;
            font-size: 8px;
        }
        .stats-bar {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .stats-bar td {
            border: 1px solid #cbd5e1;
            padding: 5px 8px;
            text-align: center;
            background: #ffffff;
        }
        .stat-num {
            font-size: 12px;
            font-weight: bold;
            color: #0f2952;
        }
        .stat-label {
            font-size: 8px;
            color: #64748b;
            text-transform: uppercase;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        .data-table th {
            background: #0f2952;
            color: #ffffff;
            text-align: left;
            padding: 5px 6px;
            font-size: 8.5px;
            text-transform: uppercase;
            border: 1px solid #0f2952;
        }
        .data-table td {
            padding: 5px 6px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
            font-size: 8.5px;
            word-wrap: break-word;
        }
        .data-table tr:nth-child(even) td {
            background: #f8fafc;
        }
        .badge {
            display: inline-block;
            padding: 2px 5px;
            border-radius: 3px;
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .badge-sent {
            background: #dcfce7;
            color: #166534;
        }
        .badge-failed {
            background: #fee2e2;
            color: #991b1b;
        }
        .badge-pending {
            background: #e0f2fe;
            color: #075985;
        }
        .badge-cancelled {
            background: #f1f5f9;
            color: #475569;
        }
        .footer {
            margin-top: 12px;
            padding-top: 6px;
            border-top: 1px solid #cbd5e1;
            font-size: 8px;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    <p class="title">TAMep - Reporte de Pasajeros Notificados por SMS</p>
                    <p class="subtitle">Empresa Pública de Transporte Aéreo Militar • Sistema CRM+ / GoIP Entel</p>
                </td>
                <td style="text-align: right; vertical-align: bottom; font-size: 8.5px; color: #475569;">
                    Generado: {{ now()->format('d/m/Y H:i') }}
                </td>
            </tr>
        </table>
    </div>

    <div class="meta-box">
        <table class="meta-table">
            <tr>
                <td style="width: 45%;">
                    <span class="meta-label">Campaña:</span><br>
                    <strong>{{ $campaign->title }}</strong>
                </td>
                <td style="width: 20%;">
                    <span class="meta-label">Fecha de Envío:</span><br>
                    {{ $campaign->created_at?->format('d/m/Y H:i') ?? '-' }}
                </td>
                <td style="width: 20%;">
                    <span class="meta-label">Vuelo / Ruta:</span><br>
                    {{ $campaign->filters['flight_number'] ?? 'N/A' }}
                    @if(!empty($campaign->filters['origin']) && !empty($campaign->filters['destination']))
                        ({{ $campaign->filters['origin'] }} - {{ $campaign->filters['destination'] }})
                    @endif
                </td>
                <td style="width: 15%;">
                    <span class="meta-label">Responsable:</span><br>
                    {{ $campaign->user?->name ?? 'Sistema' }}
                </td>
            </tr>
        </table>
    </div>

    <table class="stats-bar">
        <tr>
            <td>
                <div class="stat-num">{{ $campaign->total_recipients }}</div>
                <div class="stat-label">Total Pasajeros</div>
            </td>
            <td>
                <div class="stat-num" style="color: #15803d;">{{ $campaign->sent_count }}</div>
                <div class="stat-label">Entregados</div>
            </td>
            <td>
                <div class="stat-num" style="color: #b91c1c;">{{ $campaign->failed_count }}</div>
                <div class="stat-label">Fallidos</div>
            </td>
            <td>
                <div class="stat-num" style="color: #0369a1;">{{ max(0, $campaign->total_recipients - $campaign->sent_count - $campaign->failed_count) }}</div>
                <div class="stat-label">En Cola / Otros</div>
            </td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: 17%;">Pasajero</th>
                <th style="width: 8%;">PNR</th>
                <th style="width: 10%;">Teléfono</th>
                <th style="width: 7%;">Vuelo</th>
                <th style="width: 8%;">Línea</th>
                <th style="width: 9%;">Estado</th>
                <th style="width: 37%;">Mensaje Recibido</th>
            </tr>
        </thead>
        <tbody>
            @forelse($recipients as $idx => $r)
                @php
                    $pnr = $r->booking_reference ?: ($r->lead?->booking_reference ?: '-');
                    $lineLabel = '-';
                    if ($r->channel_used === 'sms_l1' || ($r->gateway_message_id && str_starts_with($r->gateway_message_id, 'L1:'))) {
                        $lineLabel = 'Línea 1';
                    } elseif ($r->channel_used === 'sms_l2' || ($r->gateway_message_id && str_starts_with($r->gateway_message_id, 'L2:'))) {
                        $lineLabel = 'Línea 2';
                    }

                    $statusClass = 'badge-pending';
                    $statusLabel = 'En cola';
                    if ($r->status === 'sent') {
                        $statusClass = 'badge-sent';
                        $statusLabel = 'Entregado';
                    } elseif ($r->status === 'failed') {
                        $statusClass = 'badge-failed';
                        $statusLabel = 'Fallido';
                    } elseif ($r->status === 'cancelled') {
                        $statusClass = 'badge-cancelled';
                        $statusLabel = 'Cancelado';
                    }
                @endphp
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td><strong>{{ $r->passenger_name ?: 'Pasajero' }}</strong></td>
                    <td>{{ $pnr }}</td>
                    <td>{{ $r->phone }}</td>
                    <td>{{ $r->flight_number ?: '-' }}</td>
                    <td>{{ $lineLabel }}</td>
                    <td><span class="badge {{ $statusClass }}">{{ $statusLabel }}</span></td>
                    <td>{{ $r->message ?: $campaign->message }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="text-align: center; padding: 14px; color: #64748b;">
                        No existen pasajeros registrados en esta campaña.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        Documento generado automáticamente por CRM+ TAMep • Campaña #{{ $campaign->id }}
    </div>
</body>
</html>
