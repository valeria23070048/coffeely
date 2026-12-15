<?php

use Livewire\Component;
use Livewire\WithFileUploads;
use App\Models\Producto;
use App\Models\Pedido;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

new class extends Component
{
    use WithFileUploads;

    public $tabActiva = 'pedidos';

    // Nuevo producto
    public $nombre = '';
    public $descripcion = '';
    public $precio = '';
    public $categoria = 'desayunos';
    public $imagen;

    // Modal Foto
    public $productoEditandoFotoId = null;
    public $productoEditandoFotoNombre = '';

    // Modal Editar Producto
    public $productoEditandoId = null;
    public $editNombre = '';
    public $editDescripcion = '';
    public $editPrecio = '';
    public $editCategoria = 'desayunos';

    // Modal Confirmar Borrado
    public $productoBorrandoId = null;
    public $productoBorrandoNombre = '';

    // Corte diario
    public $fechaCorte;

    public function mount()
    {
        $this->fechaCorte = Carbon::now('America/Merida')->format('Y-m-d');
    }

    public function agregarProducto()
    {
        $this->validate([
            'nombre' => 'required|min:3',
            'precio' => 'required|numeric|min:1',
            'categoria' => 'required',
        ]);

        $rutaImagen = null;
        if ($this->imagen) {
            if (!file_exists(public_path('images/productos'))) {
                mkdir(public_path('images/productos'), 0777, true);
            }
            $ext = strtolower($this->imagen->getClientOriginalExtension());
            $nombreArchivo = 'prod_new_' . time() . '.' . $ext;
            $this->imagen->storeAs('productos_temp', $nombreArchivo);
            rename(storage_path('app/private/productos_temp/' . $nombreArchivo), public_path('images/productos/' . $nombreArchivo));
            $rutaImagen = '/images/productos/' . $nombreArchivo;
        }

        Producto::create([
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'precio' => $this->precio,
            'categoria' => $this->categoria,
            'imagen' => $rutaImagen,
            'disponible' => true,
        ]);

        $this->reset(['nombre', 'descripcion', 'precio', 'imagen']);
        session()->flash('status', 'Producto agregado al menú.');
    }

    public function abrirModalFoto($id, $nombre)
    {
        $this->productoEditandoFotoId = $id;
        $this->productoEditandoFotoNombre = $nombre;
    }

    public function cerrarModalFoto()
    {
        $this->productoEditandoFotoId = null;
        $this->productoEditandoFotoNombre = '';
    }

    public function abrirModalEditar($id)
    {
        $prod = Producto::findOrFail($id);
        $this->productoEditandoId = $prod->id;
        $this->editNombre = $prod->nombre;
        $this->editDescripcion = $prod->descripcion;
        $this->editPrecio = $prod->precio;
        $this->editCategoria = $prod->categoria;
        $this->resetErrorBag();
    }

    public function cerrarModalEditar()
    {
        $this->productoEditandoId = null;
        $this->reset(['editNombre', 'editDescripcion', 'editPrecio', 'editCategoria']);
    }

    public function guardarEdicionProducto()
    {
        $this->validate([
            'editNombre' => 'required|min:2',
            'editPrecio' => 'required|numeric|min:0.5',
            'editCategoria' => 'required',
        ]);

        if ($this->productoEditandoId) {
            Producto::where('id', $this->productoEditandoId)->update([
                'nombre' => $this->editNombre,
                'descripcion' => $this->editDescripcion,
                'precio' => $this->editPrecio,
                'categoria' => $this->editCategoria,
            ]);
            session()->flash('status', 'Producto actualizado correctamente.');
            $this->cerrarModalEditar();
        }
    }

    public function confirmarBorrado($id, $nombre)
    {
        $this->productoBorrandoId = $id;
        $this->productoBorrandoNombre = $nombre;
    }

    public function cancelarBorrado()
    {
        $this->productoBorrandoId = null;
        $this->productoBorrandoNombre = '';
    }

    public function eliminarProducto()
    {
        if ($this->productoBorrandoId) {
            $tienePedidos = DB::table('detalle_pedidos')->where('producto_id', $this->productoBorrandoId)->exists();

            if ($tienePedidos) {
                Producto::where('id', $this->productoBorrandoId)->update(['disponible' => false]);
                session()->flash('status', 'El producto tiene pedidos previos en el historial; se marcó como Agotado para conservar los registros.');
            } else {
                Producto::where('id', $this->productoBorrandoId)->delete();
                session()->flash('status', 'Producto eliminado del menú.');
            }

            $this->cancelarBorrado();
        }
    }

    public function actualizarPrecio($id, $nuevoPrecio)
    {
        if ($nuevoPrecio > 0) {
            Producto::where('id', $id)->update(['precio' => $nuevoPrecio]);
            session()->flash('status', 'Precio actualizado correctamente.');
        }
    }

    public function toggleDisponible($id)
    {
        $prod = Producto::findOrFail($id);
        $prod->update(['disponible' => !$prod->disponible]);
    }

    public function marcarListo($pedidoId)
    {
        Pedido::where('id', $pedidoId)->update(['estatus' => 'listo']);
        session()->flash('status', 'Pedido marcado como LISTO para recoger.');
    }

    public function marcarEntregado($pedidoId)
    {
        Pedido::where('id', $pedidoId)->update(['estatus' => 'entregado']);
        session()->flash('status', 'Pedido entregado y guardado en el historial.');
    }

    public function generarYGuardarCorte()
    {
        if (!$this->fechaCorte) {
            return;
        }

        $pedidosDelDia = Pedido::with('detalles.producto')->get()->filter(function ($ped) {
            return $ped->created_at->timezone('America/Merida')->format('Y-m-d') === $this->fechaCorte;
        });

        $resumenProductos = [];
        $detallePedidos = [];

        foreach ($pedidosDelDia as $ped) {
            $itemsTexto = [];
            foreach ($ped->detalles as $det) {
                $nombreProd = $det->producto->nombre ?? 'Producto';
                $itemsTexto[] = $det->cantidad . 'x ' . $nombreProd;

                if (!isset($resumenProductos[$nombreProd])) {
                    $resumenProductos[$nombreProd] = [
                        'nombre' => $nombreProd,
                        'cantidad' => 0,
                        'subtotal' => 0,
                    ];
                }
                $resumenProductos[$nombreProd]['cantidad'] += $det->cantidad;
                $resumenProductos[$nombreProd]['subtotal'] += $det->subtotal;
            }

            $detallePedidos[] = [
                'id' => $ped->id,
                'hora' => $ped->created_at->timezone('America/Merida')->format('h:i A'),
                'cliente' => $ped->nombre_alumno,
                'carrera' => $ped->carrera,
                'items' => implode(', ', $itemsTexto),
                'total' => $ped->total,
            ];
        }

        $corteId = DB::table('cortes_caja')->insertGetId([
            'fecha_corte' => $this->fechaCorte,
            'total_pedidos' => $pedidosDelDia->count(),
            'total_ventas' => $pedidosDelDia->sum('total'),
            'resumen_productos' => json_encode(array_values($resumenProductos)),
            'detalle_pedidos' => json_encode($detallePedidos),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        session()->flash('status', 'Corte diario generado y guardado permanentemente en el registro.');
        return redirect()->route('cafeteria.corte.pdf', $corteId);
    }

    public function with(): array
    {
        $todosLosPedidos = Pedido::with('detalles.producto')->latest()->get();

        $pedidosFechaSeleccionada = $todosLosPedidos->filter(function ($ped) {
            return $ped->created_at->timezone('America/Merida')->format('Y-m-d') === $this->fechaCorte;
        });

        $cortesGuardados = DB::table('cortes_caja')->orderByDesc('id')->get();

        return [
            'productos' => Producto::orderBy('categoria')->get(),
            'pedidos' => $todosLosPedidos->whereIn('estatus', ['pendiente', 'listo']),
            'historialPedidos' => $todosLosPedidos,
            'pedidosFechaSeleccionada' => $pedidosFechaSeleccionada,
            'cortesGuardados' => $cortesGuardados,
        ];
    }
};
?>

<div class="min-h-screen bg-[#4A2810] flex justify-center" @if($tabActiva === 'pedidos') wire:poll.5s @endif>
    <div class="w-full max-w-4xl bg-gradient-to-b from-[#6F3E1D] via-[#7B4622] to-[#593015] border-x-[14px] border-[#3D1F0A] shadow-2xl flex flex-col min-h-screen">

        <!-- BARRA SUPERIOR DE NAVEGACIÓN -->
        <nav class="flex flex-wrap items-center justify-between px-6 py-3 border-b-2 border-[#3D1F0A] bg-[#FAF8F5] gap-3">
            <div class="flex items-center gap-3">
                <span class="text-2xl font-black text-amber-500 lowercase">coffeely</span>
                <span class="text-xs font-bold px-2.5 py-0.5 rounded-full bg-amber-100 text-[#8B4513] border border-amber-300">
                    Cafetería
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs sm:text-sm font-bold">
                <button wire:click="$set('tabActiva', 'pedidos')"
                        class="px-3 py-1.5 rounded-md transition cursor-pointer {{ $tabActiva === 'pedidos' ? 'bg-amber-400 text-zinc-900 border border-zinc-800' : 'text-zinc-700 hover:text-amber-600' }}">
                    Pedidos Activos ({{ count($pedidos) }})
                </button>
                <button wire:click="$set('tabActiva', 'historial')"
                        class="px-3 py-1.5 rounded-md transition cursor-pointer {{ $tabActiva === 'historial' ? 'bg-amber-400 text-zinc-900 border border-zinc-800' : 'text-zinc-700 hover:text-amber-600' }}">
                    Historial y Cortes ({{ count($historialPedidos) }})
                </button>
                <button wire:click="$set('tabActiva', 'productos')"
                        class="px-3 py-1.5 rounded-md transition cursor-pointer {{ $tabActiva === 'productos' ? 'bg-amber-400 text-zinc-900 border border-zinc-800' : 'text-zinc-700 hover:text-amber-600' }}">
                    Editar Menú y Precios
                </button>
            </div>

            <div class="flex items-center gap-3">
                <a href="{{ route('home') }}" class="text-xs font-bold text-zinc-600 hover:text-amber-600">
                    Ver Menú
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="px-3 py-1 text-xs font-bold rounded-full border border-zinc-400 hover:bg-zinc-200 cursor-pointer">
                        Salir
                    </button>
                </form>
            </div>
        </nav>

        @if (session()->has('status'))
            <div class="bg-emerald-100 border-b border-emerald-400 text-emerald-900 px-4 py-2 text-center text-sm font-bold">
                {{ session('status') }}
            </div>
        @endif

        <main class="flex-1 p-6 sm:p-8">

            <!-- PESTAÑA 1: PEDIDOS ACTIVOS -->
            @if ($tabActiva === 'pedidos')
                <div class="flex justify-between items-center mb-6">
                    <h2 class="text-2xl font-extrabold text-white">Pedidos Activos</h2>
                    <span class="text-xs text-amber-200 flex items-center gap-1.5 font-semibold">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        Actualizando en vivo
                    </span>
                </div>

                @if ($pedidos->isEmpty())
                    <div class="bg-[#FAF8F5] border-2 border-[#3D1F0A] rounded-2xl p-12 text-center shadow-md">
                        <p class="text-zinc-600 font-semibold">No hay pedidos pendientes por el momento.</p>
                    </div>
                @else
                    <div class="space-y-4">
                        @foreach ($pedidos as $ped)
                            <div class="p-5 bg-[#FAF8F5] border-2 {{ $ped->estatus === 'listo' ? 'border-emerald-500' : 'border-[#3D1F0A]' }} rounded-2xl shadow-md">
                                <div class="flex flex-col sm:flex-row justify-between gap-4">
                                    <div class="space-y-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-xs font-extrabold px-2.5 py-0.5 rounded-full {{ $ped->estatus === 'listo' ? 'bg-emerald-600 text-white' : 'bg-amber-400 text-zinc-900' }}">
                                                {{ $ped->estatus === 'listo' ? 'LISTO · PUEDE PASAR A BUSCAR' : 'EN PREPARACIÓN' }}
                                            </span>
                                            <span class="text-xs text-zinc-500 font-medium">
                                                Pedido #{{ $ped->id }} · {{ $ped->created_at->timezone('America/Merida')->format('h:i A') }} ({{ $ped->created_at->diffForHumans() }})
                                            </span>
                                        </div>

                                        <h3 class="text-lg font-extrabold text-zinc-900">
                                            {{ $ped->nombre_alumno }}
                                            <span class="text-sm font-normal text-[#8B3A2B]">({{ $ped->carrera }} · {{ $ped->semestre }})</span>
                                        </h3>
                                        <p class="text-xs font-semibold text-zinc-600">Teléfono Voucher: {{ $ped->telefono }}</p>

                                        <ul class="pt-2 border-t border-zinc-300 space-y-1 text-sm font-medium text-zinc-800">
                                            @foreach ($ped->detalles as $det)
                                                <li class="flex justify-between max-w-sm">
                                                    <span><strong>{{ $det->cantidad }}x</strong> {{ $det->producto->nombre ?? 'Producto' }}</span>
                                                    <span class="text-zinc-500">${{ number_format($det->subtotal, 2) }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>

                                    <div class="flex flex-col justify-between items-start sm:items-end border-t sm:border-t-0 pt-3 sm:pt-0 border-zinc-300 gap-3">
                                        <p class="text-xl font-extrabold text-emerald-700">
                                            Total: ${{ number_format($ped->total, 2) }} MXN
                                        </p>

                                        <div class="flex flex-col gap-2 w-full sm:w-auto">
                                            @if ($ped->estatus === 'pendiente')
                                                <button wire:click="marcarListo({{ $ped->id }})"
                                                        class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs rounded-full shadow transition cursor-pointer">
                                                    Pedido listo: puede pasar a buscar
                                                </button>
                                            @else
                                                @php
                                                    $telLimpio = preg_replace('/[^0-9]/', '', $ped->telefono);
                                                    $msgWa = urlencode("Hola {$ped->nombre_alumno}, tu pedido #{$ped->id} de COFFEELY ya está listo. Puedes pasar a buscarlo a la cafetería.");
                                                @endphp
                                                <a href="https://wa.me/52{{ $telLimpio }}?text={{ $msgWa }}" target="_blank"
                                                   class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-full text-center shadow transition">
                                                    Avisar por WhatsApp
                                                </a>

                                                <button wire:click="marcarEntregado({{ $ped->id }})"
                                                        class="px-4 py-2 bg-zinc-800 hover:bg-zinc-900 text-white font-bold text-xs rounded-full transition cursor-pointer">
                                                    Confirmar Entregado
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            @endif

            <!-- PESTAÑA 2: HISTORIAL, CORTE DIARIO Y CORTES GUARDADOS -->
            @if ($tabActiva === 'historial')
                <div class="space-y-6">
                    <div class="flex flex-wrap justify-between items-center gap-3">
                        <div>
                            <h2 class="text-2xl font-extrabold text-white">Registro e Inventario de Pedidos</h2>
                            <p class="text-xs text-amber-200">Historial permanente de ventas y generación de cortes diarios en PDF.</p>
                        </div>

                        <div class="flex gap-3">
                            <div class="bg-[#FAF8F5] border-2 border-[#3D1F0A] rounded-xl px-4 py-2 text-center shadow-sm">
                                <span class="text-[11px] font-bold uppercase text-zinc-500 block">Total Pedidos</span>
                                <strong class="text-xl font-extrabold text-[#593015]">{{ $historialPedidos->count() }}</strong>
                            </div>
                            <div class="bg-[#FAF8F5] border-2 border-emerald-600 rounded-xl px-4 py-2 text-center shadow-sm">
                                <span class="text-[11px] font-bold uppercase text-zinc-500 block">Ventas Totales</span>
                                <strong class="text-xl font-extrabold text-emerald-700">${{ number_format($historialPedidos->sum('total'), 2) }}</strong>
                            </div>
                        </div>
                    </div>

                    <!-- SECCIÓN GENERAR CORTE POR DÍA -->
                    <div class="bg-[#FAF8F5] border-2 border-[#3D1F0A] rounded-2xl p-5 shadow-md space-y-4">
                        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-zinc-300 pb-4">
                            <div>
                                <h3 class="text-lg font-extrabold text-[#593015]">Generar Corte por Día</h3>
                                <p class="text-xs text-zinc-600">Selecciona la fecha para calcular el cierre y guardar el reporte en PDF.</p>
                            </div>

                            <div class="flex flex-wrap items-center gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold uppercase text-zinc-600 mb-1">Fecha del corte:</label>
                                    <input type="date" wire:model.live="fechaCorte"
                                           class="px-3 py-1.5 rounded-lg border-2 border-zinc-400 bg-white text-sm font-bold text-zinc-900">
                                </div>

                                <button type="button"
                                        wire:click="generarYGuardarCorte"
                                        class="px-5 py-2.5 bg-[#593015] hover:bg-[#3D1F0A] text-white font-extrabold text-xs rounded-full shadow transition cursor-pointer mt-4 sm:mt-0">
                                    Realizar Corte y Guardar en PDF
                                </button>
                            </div>
                        </div>

                        <!-- Vista previa del día seleccionado -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-center">
                            <div class="bg-white border border-zinc-300 rounded-xl p-3">
                                <span class="text-[11px] font-bold uppercase text-zinc-500 block">Fecha Seleccionada</span>
                                <strong class="text-base font-extrabold text-zinc-800">
                                    {{ $fechaCorte ? \Carbon\Carbon::parse($fechaCorte)->format('d/m/Y') : '-' }}
                                </strong>
                            </div>
                            <div class="bg-white border border-zinc-300 rounded-xl p-3">
                                <span class="text-[11px] font-bold uppercase text-zinc-500 block">Pedidos del Día</span>
                                <strong class="text-base font-extrabold text-[#8B4513]">{{ $pedidosFechaSeleccionada->count() }}</strong>
                            </div>
                            <div class="bg-white border border-zinc-300 rounded-xl p-3">
                                <span class="text-[11px] font-bold uppercase text-zinc-500 block">Total del Día</span>
                                <strong class="text-base font-extrabold text-emerald-700">${{ number_format($pedidosFechaSeleccionada->sum('total'), 2) }} MXN</strong>
                            </div>
                        </div>
                    </div>

                    <!-- REGISTRO PERMANENTE DE CORTES GUARDADOS -->
                    <div class="bg-[#FAF8F5] border-2 border-[#3D1F0A] rounded-2xl overflow-hidden shadow-md">
                        <div class="px-5 py-3.5 bg-amber-100 border-b-2 border-zinc-300 flex justify-between items-center">
                            <h3 class="text-sm font-extrabold uppercase text-[#593015]">Cortes Guardados (Historial de Documentos PDF)</h3>
                            <span class="text-xs font-bold text-[#8B4513]">{{ $cortesGuardados->count() }} registros</span>
                        </div>

                        @if ($cortesGuardados->isEmpty())
                            <div class="p-6 text-center text-xs text-zinc-500 font-medium">
                                Aún no se ha generado ningún corte diario. Usa el botón superior para crear y guardar el primero.
                            </div>
                        @else
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse text-sm">
                                    <thead>
                                        <tr class="bg-stone-100 border-b border-zinc-300 text-xs font-extrabold uppercase text-zinc-700">
                                            <th class="py-2.5 px-4">Folio Corte</th>
                                            <th class="py-2.5 px-4">Día del Corte</th>
                                            <th class="py-2.5 px-4">Fecha y Hora de Creación</th>
                                            <th class="py-2.5 px-4">Pedidos</th>
                                            <th class="py-2.5 px-4">Total Vendido</th>
                                            <th class="py-2.5 px-4 text-right">Documento</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-zinc-200">
                                        @foreach ($cortesGuardados as $corte)
                                            <tr class="hover:bg-white">
                                                <td class="py-2.5 px-4 font-extrabold text-zinc-900">
                                                    #{{ str_pad($corte->id, 4, '0', STR_PAD_LEFT) }}
                                                </td>
                                                <td class="py-2.5 px-4 font-bold text-[#593015]">
                                                    {{ \Carbon\Carbon::parse($corte->fecha_corte)->format('d/m/Y') }}
                                                </td>
                                                <td class="py-2.5 px-4 text-xs text-zinc-600">
                                                    {{ \Carbon\Carbon::parse($corte->created_at)->timezone('America/Merida')->format('d/m/Y h:i A') }}
                                                </td>
                                                <td class="py-2.5 px-4 font-bold text-zinc-800">
                                                    {{ $corte->total_pedidos }}
                                                </td>
                                                <td class="py-2.5 px-4 font-extrabold text-emerald-700">
                                                    ${{ number_format($corte->total_ventas, 2) }}
                                                </td>
                                                <td class="py-2.5 px-4 text-right">
                                                    <a href="{{ route('cafeteria.corte.pdf', $corte->id) }}" target="_blank"
                                                       class="inline-block px-3 py-1 bg-amber-400 hover:bg-amber-500 text-zinc-900 border border-zinc-800 rounded-full text-xs font-extrabold transition">
                                                        Ver / Guardar PDF
                                                    </a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                    <!-- TABLA GENERAL DE TODOS LOS PEDIDOS -->
                    <div class="bg-[#FAF8F5] border-2 border-[#3D1F0A] rounded-2xl overflow-hidden shadow-md">
                        <div class="px-5 py-3.5 bg-amber-100 border-b-2 border-zinc-300">
                            <h3 class="text-sm font-extrabold uppercase text-[#593015]">Detalle Completo de Pedidos</h3>
                        </div>

                        @if ($historialPedidos->isEmpty())
                            <div class="p-10 text-center">
                                <p class="text-zinc-500 font-medium">Aún no se ha registrado ningún pedido en el historial.</p>
                            </div>
                        @else
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse text-sm">
                                    <thead>
                                        <tr class="bg-stone-100 border-b-2 border-zinc-300 text-xs font-extrabold uppercase text-[#593015]">
                                            <th class="py-3 px-4">Folio</th>
                                            <th class="py-3 px-4">Fecha y Hora</th>
                                            <th class="py-3 px-4">Persona que pidió</th>
                                            <th class="py-3 px-4">Pedido</th>
                                            <th class="py-3 px-4">Total</th>
                                            <th class="py-3 px-4">Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-zinc-200">
                                        @foreach ($historialPedidos as $hist)
                                            @php
                                                $fechaHora = $hist->created_at->timezone('America/Merida');
                                            @endphp
                                            <tr class="hover:bg-white">
                                                <td class="py-3 px-4 font-extrabold text-zinc-900">
                                                    #{{ str_pad($hist->id, 4, '0', STR_PAD_LEFT) }}
                                                </td>
                                                <td class="py-3 px-4 text-xs">
                                                    <strong class="block text-zinc-900">{{ $fechaHora->format('h:i A') }}</strong>
                                                    <span class="text-zinc-500">{{ $fechaHora->format('d/m/Y') }}</span>
                                                </td>
                                                <td class="py-3 px-4">
                                                    <strong class="block text-zinc-900">{{ $hist->nombre_alumno }}</strong>
                                                    <span class="text-xs text-[#8B3A2B]">{{ $hist->carrera }} · Tel: {{ $hist->telefono }}</span>
                                                </td>
                                                <td class="py-3 px-4 text-xs text-zinc-700">
                                                    @foreach ($hist->detalles as $det)
                                                        <div>{{ $det->cantidad }}x {{ $det->producto->nombre ?? 'Producto' }}</div>
                                                    @endforeach
                                                </td>
                                                <td class="py-3 px-4 font-extrabold text-emerald-700">
                                                    ${{ number_format($hist->total, 2) }}
                                                </td>
                                                <td class="py-3 px-4">
                                                    <span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold uppercase
                                                        {{ $hist->estatus === 'entregado' ? 'bg-zinc-200 text-zinc-800' : ($hist->estatus === 'listo' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800') }}">
                                                        {{ $hist->estatus ?? 'pendiente' }}
                                                    </span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <!-- PESTAÑA 3: EDITAR MENÚ, FOTOS, EDITAR Y BORRAR PRODUCTOS -->
            @if ($tabActiva === 'productos')
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- Formulario nuevo producto -->
                    <div class="bg-[#FAF8F5] border-2 border-[#3D1F0A] p-5 rounded-2xl h-fit shadow-md">
                        <h3 class="text-lg font-extrabold text-[#593015] mb-4">Nuevo Producto</h3>
                        <form wire:submit="agregarProducto" class="space-y-3 text-sm">
                            <div>
                                <label class="block font-bold mb-1 text-zinc-800">Nombre:</label>
                                <input type="text" wire:model="nombre" class="w-full px-3 py-1.5 rounded-lg border border-zinc-400 bg-white">
                                @error('nombre') <span class="text-red-600 text-xs">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block font-bold mb-1 text-zinc-800">Descripción:</label>
                                <textarea wire:model="descripcion" rows="2" class="w-full px-3 py-1.5 rounded-lg border border-zinc-400 bg-white"></textarea>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block font-bold mb-1 text-zinc-800">Precio:</label>
                                    <input type="number" step="0.50" wire:model="precio" class="w-full px-3 py-1.5 rounded-lg border border-zinc-400 bg-white">
                                </div>
                                <div>
                                    <label class="block font-bold mb-1 text-zinc-800">Categoría:</label>
                                    <select wire:model="categoria" class="w-full px-2 py-1.5 rounded-lg border border-zinc-400 bg-white">
                                        <option value="desayunos">Desayunos</option>
                                        <option value="snacks">Sabritas</option>
                                        <option value="dulces">Dulces</option>
                                        <option value="bebidas">Refrescos</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block font-bold mb-1 text-zinc-800">Foto:</label>
                                <input type="file" wire:model="imagen" accept="image/*" class="w-full text-xs">
                            </div>
                            <button type="submit" class="w-full py-2.5 bg-amber-400 hover:bg-amber-500 border border-zinc-800 font-extrabold rounded-full cursor-pointer">
                                Guardar Producto
                            </button>
                        </form>
                    </div>

                    <!-- Lista editable de productos -->
                    <div class="md:col-span-2 bg-[#FAF8F5] border-2 border-[#3D1F0A] p-5 rounded-2xl shadow-md">
                        <h3 class="text-lg font-extrabold text-[#593015] mb-4">Productos del Menú</h3>
                        <div class="divide-y divide-zinc-300">
                            @foreach ($productos as $prod)
                                <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-14 h-14 rounded-xl border border-zinc-300 bg-stone-100 overflow-hidden flex items-center justify-center text-[10px] font-bold text-zinc-500 shrink-0">
                                            @if($prod->imagen)
                                                <img src="{{ $prod->imagen }}" class="w-full h-full object-cover">
                                            @else
                                                Sin foto
                                            @endif
                                        </div>
                                        <div>
                                            <p class="font-bold text-zinc-900">{{ $prod->nombre }}</p>
                                            <p class="text-xs text-[#8B3A2B] capitalize mb-1.5">{{ $prod->categoria }} · ID #{{ $prod->id }}</p>
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <button type="button"
                                                        wire:click="abrirModalFoto({{ $prod->id }}, '{{ addslashes($prod->nombre) }}')"
                                                        class="px-2.5 py-1 bg-amber-200 hover:bg-amber-300 text-[#593015] border border-amber-500 rounded-full text-[11px] font-extrabold cursor-pointer transition">
                                                    {{ $prod->imagen ? 'Cambiar foto' : 'Subir foto' }}
                                                </button>
                                                <button type="button"
                                                        wire:click="abrirModalEditar({{ $prod->id }})"
                                                        class="px-2.5 py-1 bg-white hover:bg-zinc-100 text-zinc-800 border border-zinc-400 rounded-full text-[11px] font-extrabold cursor-pointer transition">
                                                    Editar
                                                </button>
                                                <button type="button"
                                                        wire:click="confirmarBorrado({{ $prod->id }}, '{{ addslashes($prod->nombre) }}')"
                                                        class="px-2.5 py-1 bg-red-50 hover:bg-red-100 text-red-700 border border-red-300 rounded-full text-[11px] font-extrabold cursor-pointer transition">
                                                    Borrar
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-3 self-end sm:self-center">
                                        <div class="flex items-center gap-1">
                                            <span class="text-sm font-bold text-emerald-700">$</span>
                                            <input type="number" step="0.50"
                                                   value="{{ $prod->precio }}"
                                                   wire:change="actualizarPrecio({{ $prod->id }}, $event.target.value)"
                                                   class="w-20 px-2 py-1 rounded border border-zinc-400 bg-white text-sm font-bold text-emerald-700">
                                        </div>
                                        <button wire:click="toggleDisponible({{ $prod->id }})"
                                                class="px-3 py-1 rounded-full text-xs font-extrabold cursor-pointer {{ $prod->disponible ? 'bg-emerald-100 text-emerald-800 border border-emerald-400' : 'bg-red-100 text-red-800 border border-red-400' }}">
                                            {{ $prod->disponible ? 'Disponible' : 'Agotado' }}
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            <!-- MODAL SUBIR / CAMBIAR FOTO -->
            @if ($productoEditandoFotoId)
                <div class="fixed inset-0 z-50 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4">
                    <div class="bg-[#FAF8F5] border-4 border-[#3D1F0A] rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
                        <div class="flex justify-between items-center border-b border-zinc-300 pb-3">
                            <h3 class="text-lg font-extrabold text-[#593015]">
                                Foto de: {{ $productoEditandoFotoNombre }}
                            </h3>
                            <button type="button" wire:click="cerrarModalFoto" class="text-zinc-500 hover:text-zinc-900 font-bold text-sm cursor-pointer">Cerrar</button>
                        </div>

                        <form method="POST"
                              action="{{ route('cafeteria.producto.foto', $productoEditandoFotoId) }}"
                              enctype="multipart/form-data"
                              class="space-y-4">
                            @csrf
                            <div>
                                <label class="block text-xs font-bold uppercase text-zinc-700 mb-2">
                                    Selecciona la imagen (JPG, JPEG, PNG, WEBP):
                                </label>
                                <input type="file"
                                       name="foto"
                                       required
                                       accept="image/*"
                                       class="block w-full text-sm text-zinc-700 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-extrabold file:bg-amber-400 file:text-zinc-900 hover:file:bg-amber-500 cursor-pointer border-2 border-dashed border-zinc-400 rounded-xl p-2 bg-white">
                            </div>

                            <div class="flex gap-2.5 pt-2">
                                <button type="button"
                                        wire:click="cerrarModalFoto"
                                        class="w-1/2 py-2.5 bg-white hover:bg-zinc-100 border-2 border-zinc-400 text-zinc-700 font-bold rounded-full text-sm cursor-pointer">
                                    Cancelar
                                </button>
                                <button type="submit"
                                        class="w-1/2 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold rounded-full text-sm shadow-md cursor-pointer">
                                    Guardar Foto
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            <!-- MODAL EDITAR PRODUCTO -->
            @if ($productoEditandoId)
                <div class="fixed inset-0 z-50 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4">
                    <div class="bg-[#FAF8F5] border-4 border-[#3D1F0A] rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
                        <div class="flex justify-between items-center border-b border-zinc-300 pb-3">
                            <h3 class="text-lg font-extrabold text-[#593015]">
                                Editar Producto
                            </h3>
                            <button type="button" wire:click="cerrarModalEditar" class="text-zinc-500 hover:text-zinc-900 font-bold text-sm cursor-pointer">Cerrar</button>
                        </div>

                        <form wire:submit="guardarEdicionProducto" class="space-y-3 text-sm">
                            <div>
                                <label class="block font-bold mb-1 text-zinc-800">Nombre:</label>
                                <input type="text" wire:model="editNombre" class="w-full px-3 py-1.5 rounded-lg border border-zinc-400 bg-white">
                                @error('editNombre') <span class="text-red-600 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block font-bold mb-1 text-zinc-800">Descripción:</label>
                                <textarea wire:model="editDescripcion" rows="2" class="w-full px-3 py-1.5 rounded-lg border border-zinc-400 bg-white"></textarea>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block font-bold mb-1 text-zinc-800">Precio ($):</label>
                                    <input type="number" step="0.50" wire:model="editPrecio" class="w-full px-3 py-1.5 rounded-lg border border-zinc-400 bg-white">
                                    @error('editPrecio') <span class="text-red-600 text-xs">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="block font-bold mb-1 text-zinc-800">Categoría:</label>
                                    <select wire:model="editCategoria" class="w-full px-2 py-1.5 rounded-lg border border-zinc-400 bg-white">
                                        <option value="desayunos">Desayunos</option>
                                        <option value="snacks">Sabritas</option>
                                        <option value="dulces">Dulces</option>
                                        <option value="bebidas">Refrescos</option>
                                    </select>
                                </div>
                            </div>

                            <div class="flex gap-2.5 pt-3">
                                <button type="button"
                                        wire:click="cerrarModalEditar"
                                        class="w-1/2 py-2.5 bg-white hover:bg-zinc-100 border-2 border-zinc-400 text-zinc-700 font-bold rounded-full text-sm cursor-pointer">
                                    Cancelar
                                </button>
                                <button type="submit"
                                        class="w-1/2 py-2.5 bg-amber-400 hover:bg-amber-500 border border-zinc-800 text-zinc-900 font-extrabold rounded-full text-sm shadow-md cursor-pointer">
                                    Guardar Cambios
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            <!-- MODAL CONFIRMAR BORRADO DE PRODUCTO -->
            @if ($productoBorrandoId)
                <div class="fixed inset-0 z-50 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4">
                    <div class="bg-[#FAF8F5] border-4 border-[#3D1F0A] rounded-2xl max-w-sm w-full p-6 shadow-2xl space-y-4 text-center">
                        <h3 class="text-lg font-extrabold text-[#593015]">Eliminar Producto</h3>
                        <p class="text-sm text-zinc-700">
                            ¿Confirmas que deseas eliminar <strong>{{ $productoBorrandoNombre }}</strong> del menú?
                        </p>

                        <div class="flex gap-2.5 pt-2">
                            <button type="button"
                                    wire:click="cancelarBorrado"
                                    class="w-1/2 py-2.5 bg-white hover:bg-zinc-100 border-2 border-zinc-400 text-zinc-700 font-bold rounded-full text-sm cursor-pointer">
                                Cancelar
                            </button>
                            <button type="button"
                                    wire:click="eliminarProducto"
                                    class="w-1/2 py-2.5 bg-red-600 hover:bg-red-700 text-white font-extrabold rounded-full text-sm shadow-md cursor-pointer">
                                Sí, Borrar
                            </button>
                        </div>
                    </div>
                </div>
            @endif

        </main>
    </div>
</div>
