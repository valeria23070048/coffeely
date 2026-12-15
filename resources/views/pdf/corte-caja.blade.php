<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Corte de Caja #{{ str_pad($corte->id, 4, '0', STR_PAD_LEFT) }} - Coffeely</title>
    <style>
        body { font-family: Arial, sans-serif; color: #1f2937; margin: 0; padding: 30px; background: #fff; }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 3px solid #593015; padding-bottom: 15px; margin-bottom: 20px; }
        .brand { font-size: 28px; font-weight: 900; color: #d97706; letter-spacing: -1px; text-transform: lowercase; }
        .subtitle { font-size: 12px; color: #593015; font-weight: bold; text-transform: uppercase; }
        .meta { text-align: right; font-size: 12px; line-height: 1.5; }
        .cards { display: flex; gap: 15px; margin-bottom: 25px; }
        .card { flex: 1; border: 1.5px solid #d1d5db; border-radius: 8px; padding: 12px 16px; background: #faf8f5; }
        .card-label { font-size: 11px; text-transform: uppercase; color: #6b7280; font-weight: bold; }
        .card-value { font-size: 22px; font-weight: 800; color: #593015; margin-top: 4px; }
        .card-value.money { color: #047857; }
        h3 { font-size: 14px; text-transform: uppercase; color: #593015; border-bottom: 1px solid #d1d5db; padding-bottom: 6px; margin-top: 25px; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 10px; }
        th { background: #fef3c7; color: #593015; text-align: left; padding: 8px 10px; border-bottom: 2px solid #9ca3af; font-weight: bold; text-transform: uppercase; font-size: 11px; }
        td { padding: 8px 10px; border-bottom: 1px solid #e5e7eb; }
        .right { text-align: right; }
        .no-print { margin-bottom: 20px; padding: 12px; background: #fef3c7; border: 1px solid #f59e0b; border-radius: 8px; display: flex; justify-content: space-between; align-items: center; }
        .btn-print { background: #593015; color: #fff; border: none; padding: 10px 18px; border-radius: 20px; font-weight: bold; cursor: pointer; font-size: 13px; }
        @media print {
            .no-print { display: none; }
            body { padding: 10px; }
        }
    </style>
</head>
<body onload="window.print()">
    <div class="no-print">
        <span style="font-size: 13px; font-weight: bold; color: #593015;">Documento listo para guardar como PDF o imprimir.</span>
        <button onclick="window.print()" class="btn-print">Guardar en PDF / Imprimir</button>
    </div>

    <div class="header">
        <div>
            <div class="brand">coffeely</div>
            <div class="subtitle">Reporte Oficial de Corte Diario de Cafetería</div>
        </div>
        <div class="meta">
            <strong>Folio de Corte:</strong> #{{ str_pad($corte->id, 4, '0', STR_PAD_LEFT) }}<br>
            <strong>Fecha del Corte:</strong> {{ \Carbon\Carbon::parse($corte->fecha_corte)->format('d/m/Y') }}<br>
            <strong>Generado el:</strong> {{ \Carbon\Carbon::parse($corte->created_at)->timezone('America/Merida')->format('d/m/Y h:i A') }}
        </div>
    </div>

    <div class="cards">
        <div class="card">
            <div class="card-label">Pedidos del Día</div>
            <div class="card-value">{{ $corte->total_pedidos }}</div>
        </div>
        <div class="card">
            <div class="card-label">Total Vendido</div>
            <div class="card-value money">${{ number_format($corte->total_ventas, 2) }} MXN</div>
        </div>
    </div>

    <h3>Resumen de Productos Vendidos</h3>
    <table>
        <thead>
            <tr>
                <th>Producto</th>
                <th class="right">Cantidad Vendida</th>
                <th class="right">Subtotal Generado</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($productos as $prod)
                <tr>
                    <td><strong>{{ $prod['nombre'] }}</strong></td>
                    <td class="right">{{ $prod['cantidad'] }}</td>
                    <td class="right">${{ number_format($prod['subtotal'], 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3">Sin productos registrados en esta fecha.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <h3>Desglose de Pedidos del Día</h3>
    <table>
        <thead>
            <tr>
                <th>Folio</th>
                <th>Hora</th>
                <th>Cliente</th>
                <th>Artículos</th>
                <th class="right">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($pedidos as $ped)
                <tr>
                    <td>#{{ str_pad($ped['id'], 4, '0', STR_PAD_LEFT) }}</td>
                    <td>{{ $ped['hora'] }}</td>
                    <td>{{ $ped['cliente'] }} ({{ $ped['carrera'] }})</td>
                    <td>{{ $ped['items'] }}</td>
                    <td class="right"><strong>${{ number_format($ped['total'], 2) }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">No se registraron pedidos en esta fecha.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
