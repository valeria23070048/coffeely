<?php

use Livewire\Component;
use Livewire\WithFileUploads;
use App\Models\Producto;
use App\Models\Pedido;
use App\Models\DetallePedido;

new class extends Component
{
    use WithFileUploads;

    // Vistas: 'inicio', 'registro', 'menu', 'carrito', 'datos', 'pago', 'confirmacion', 'mis-pedidos'
    public $vistaActual = 'inicio';
    public $categoriaSeleccionada = 'desayunos';
    public $carrito = [];
    public $notasProducto = [];
    public $mostrarTerminos = false;

    // 1. Notificación motivadora al agregar producto
    public $alertaAgregado = null;

    // 2. Registro / Sesión por Rol ('alumno', 'personal')
    public $rolUsuario = 'alumno';
    public $sesionIniciada = false;
    public $matricula = '';
    public $nombre_alumno = '';
    public $correo_alumno = '';
    public $carrera = 'Ing. Sistemas';
    public $semestre = '5° Semestre';
    public $telefono = '';
    public $autocompletadoActivo = false;

    // 3. Método de Pago ('efectivo' o 'transferencia') y Voucher
    public $metodo_pago = 'efectivo';
    public $comprobante_pago;
    public $confirmacionFinalAbierta = false;

    // 4. Ticket y Vista del Cliente
    public $ultimoPedido = null;
    public $ultimoMetodoPago = 'Efectivo';
    public $ultimoVoucherUrl = null;
    public $ultimoDetallePersonalizado = [];
    public $tiempoEstimadoTotal = 15;
    public $correoConsulta = '';

    public function mount()
    {
        if (session()->has('datos_alumno_coffeely')) {
            $datos = session('datos_alumno_coffeely');
            $this->rolUsuario = ($datos['rolUsuario'] ?? 'alumno') === 'alumno' ? 'alumno' : 'personal';
            $this->matricula = $datos['matricula'] ?? '';
            $this->nombre_alumno = $datos['nombre_alumno'] ?? '';
            $this->correo_alumno = $datos['correo_alumno'] ?? '';
            $this->carrera = $datos['carrera'] ?? 'Ing. Sistemas';
            $this->semestre = $datos['semestre'] ?? '5° Semestre';
            $this->telefono = $datos['telefono'] ?? '';
            $this->correoConsulta = $this->correo_alumno;
            $this->sesionIniciada = !empty($this->nombre_alumno);
        }
    }

    public function entrarAlMenuDesdeInicio()
    {
        if ($this->sesionIniciada && !empty($this->nombre_alumno)) {
            $this->cambiarVista('menu', 'desayunos');
        } else {
            $this->vistaActual = 'registro';
        }
    }

    public function seleccionarRol($rol)
    {
        $this->rolUsuario = $rol;
        $this->resetErrorBag();
    }

    public function completarRegistroAcceso()
    {
        if ($this->rolUsuario === 'alumno') {
            $this->validate([
                'matricula' => 'required|min:4',
                'nombre_alumno' => 'required|min:3',
                'correo_alumno' => ['required', 'email', 'regex:/^.+@.+\.edu\.mx$/i'],
                'carrera' => 'required',
                'semestre' => 'required',
            ], [
                'matricula.required' => 'Ingresa tu matrícula escolar para identificarte.',
                'nombre_alumno.required' => 'Ingresa tu nombre completo.',
                'correo_alumno.regex' => 'Debes ingresar tu correo institucional terminado en .edu.mx (ej. 21070045@itsmotul.edu.mx).',
            ]);
        } else {
            $this->validate([
                'nombre_alumno' => 'required|min:3',
            ], [
                'nombre_alumno.required' => 'Ingresa tu nombre completo para continuar.',
            ]);

            $slugNombre = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $this->nombre_alumno));
            $this->matricula = 'PERSONAL';
            $this->correo_alumno = ($slugNombre ?: 'personal') . '@itsmotul.edu.mx';
            $this->carrera = 'Personal';
            $this->semestre = 'Escuela';
        }

        $this->sesionIniciada = true;
        $this->correoConsulta = $this->correo_alumno;

        $datosGuardar = [
            'rolUsuario' => $this->rolUsuario,
            'matricula' => trim($this->matricula),
            'nombre_alumno' => $this->nombre_alumno,
            'correo_alumno' => $this->correo_alumno,
            'carrera' => $this->carrera,
            'semestre' => $this->semestre,
            'telefono' => $this->telefono,
        ];
        session(['datos_alumno_coffeely' => $datosGuardar]);
        $this->dispatch('guardar-datos-alumno', datos: $datosGuardar);

        $this->vistaActual = 'menu';
        $this->categoriaSeleccionada = 'desayunos';
    }

    public function cerrarSesionUsuario()
    {
        session()->forget('datos_alumno_coffeely');
        $this->reset([
            'sesionIniciada', 'rolUsuario', 'matricula', 'nombre_alumno',
            'correo_alumno', 'telefono', 'carrito', 'autocompletadoActivo'
        ]);
        $this->rolUsuario = 'alumno';
        $this->carrera = 'Ing. Sistemas';
        $this->semestre = '5° Semestre';
        $this->vistaActual = 'registro';
    }

    public function cambiarVista($vista, $categoria = null)
    {
        if (in_array($vista, ['menu', 'carrito', 'datos', 'pago']) && !$this->sesionIniciada) {
            $this->vistaActual = 'registro';
            return;
        }

        $this->vistaActual = $vista;
        $this->confirmacionFinalAbierta = false;

        if ($categoria) {
            $this->categoriaSeleccionada = $categoria;
        }
        if ($vista === 'mis-pedidos' && empty($this->correoConsulta) && !empty($this->correo_alumno)) {
            $this->correoConsulta = $this->correo_alumno;
        }
    }

    public function agregarAlPedido($productoId)
    {
        $producto = Producto::findOrFail($productoId);
        $nota = trim($this->notasProducto[$productoId] ?? '');
        $claveItem = $productoId . '_' . md5($nota);

        $tiempoPrep = match ($producto->categoria) {
            'desayunos' => 12,
            'bebidas' => 3,
            default => 2,
        };

        $imagenFinal = $producto->imagen ?: (file_exists(public_path("images/productos/{$producto->id}.jpg")) ? asset("images/productos/{$producto->id}.jpg") : null);

        if (isset($this->carrito[$claveItem])) {
            $this->carrito[$claveItem]['cantidad']++;
        } else {
            $this->carrito[$claveItem] = [
                'producto_id' => $producto->id,
                'nombre' => $producto->nombre,
                'precio' => $producto->precio,
                'cantidad' => 1,
                'imagen' => $imagenFinal,
                'nota' => $nota,
                'tiempo' => $tiempoPrep,
            ];
        }

        $this->notasProducto[$productoId] = '';

        $frases = [
            '¡Qué buena elección! Tu producto se agregó al carrito.',
            '¡Excelente gusto! Pedido agregado con éxito.',
            '¡Delicioso! Ya sumamos este producto a tu orden.',
            '¡Gran selección! Tu pedido va tomando forma.',
        ];

        $this->alertaAgregado = [
            'frase' => $frases[array_rand($frases)],
            'nombre' => $producto->nombre,
            'nota' => $nota,
            'cantidad' => $this->carrito[$claveItem]['cantidad'],
            'hora' => now()->timestamp . rand(10, 99),
        ];
    }

    public function cerrarAlertaAgregado()
    {
        $this->alertaAgregado = null;
    }

    public function cambiarCantidad($claveItem, $delta)
    {
        if (!isset($this->carrito[$claveItem])) return;

        $this->carrito[$claveItem]['cantidad'] += $delta;

        if ($this->carrito[$claveItem]['cantidad'] <= 0) {
            unset($this->carrito[$claveItem]);
        }
    }

    public function getTotalProperty()
    {
        return collect($this->carrito)->sum(fn($item) => $item['precio'] * $item['cantidad']);
    }

    public function getTiempoEstimadoProperty()
    {
        if (empty($this->carrito)) return 10;
        $maxPrep = collect($this->carrito)->max('tiempo') ?? 10;
        $extraPorCantidad = max(0, (array_sum(array_column($this->carrito, 'cantidad')) - 1) * 2);
        return min(35, $maxPrep + $extraPorCantidad);
    }

    public function buscarPorMatricula()
    {
        $mat = trim($this->matricula);
        if (strlen($mat) >= 4) {
            $pedidoPrevio = Pedido::where('correo_alumno', 'like', $mat . '%')->latest()->first();
            if ($pedidoPrevio) {
                $this->nombre_alumno = $pedidoPrevio->nombre_alumno;
                $this->correo_alumno = $pedidoPrevio->correo_alumno;
                $this->carrera = $pedidoPrevio->carrera;
                $this->semestre = $pedidoPrevio->semestre;
                $this->telefono = $pedidoPrevio->telefono;
                $this->autocompletadoActivo = true;
            }
        }
        $this->dispatch('buscar-matricula-local', matricula: $mat);
    }

    public function irAMetodoPago()
    {
        $this->validate([
            'nombre_alumno' => 'required|min:3',
            'telefono' => 'required|min:10',
        ], [
            'nombre_alumno.required' => 'Verifica tu nombre para identificar tu orden.',
            'telefono.required' => 'Ingresa tu número telefónico para enviarte tu voucher.',
            'telefono.min' => 'El número telefónico debe tener al menos 10 dígitos.',
        ]);

        if (empty($this->carrito)) return;

        $this->vistaActual = 'pago';
    }

    public function validarYConfirmarPago()
    {
        if ($this->metodo_pago === 'transferencia') {
            $this->validate([
                'comprobante_pago' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
            ], [
                'comprobante_pago.required' => 'Debes adjuntar la imagen o PDF de tu comprobante de transferencia bancaria antes de confirmar.',
                'comprobante_pago.mimes' => 'El voucher debe ser una imagen (JPG, PNG, WEBP) o archivo PDF.',
                'comprobante_pago.max' => 'El archivo no debe pesar más de 5 MB.',
            ]);
        }

        $this->confirmacionFinalAbierta = true;
    }

    public function confirmarPedidoDefinitivo()
    {
        if (empty($this->carrito)) return;

        $voucherUrl = null;
        if ($this->metodo_pago === 'transferencia' && $this->comprobante_pago) {
            $ruta = $this->comprobante_pago->store('vouchers', 'public');
            $voucherUrl = asset('storage/' . $ruta);
        }

        $pedido = Pedido::create([
            'nombre_alumno' => $this->nombre_alumno,
            'correo_alumno' => $this->correo_alumno,
            'carrera' => $this->carrera,
            'semestre' => $this->semestre,
            'telefono' => $this->telefono,
            'total' => $this->total,
        ]);

        foreach ($this->carrito as $item) {
            DetallePedido::create([
                'pedido_id' => $pedido->id,
                'producto_id' => $item['producto_id'],
                'cantidad' => $item['cantidad'],
                'subtotal' => $item['precio'] * $item['cantidad'],
            ]);
        }

        $datosGuardar = [
            'rolUsuario' => $this->rolUsuario,
            'matricula' => trim($this->matricula),
            'nombre_alumno' => $this->nombre_alumno,
            'correo_alumno' => $this->correo_alumno,
            'carrera' => $this->carrera,
            'semestre' => $this->semestre,
            'telefono' => $this->telefono,
        ];
        session(['datos_alumno_coffeely' => $datosGuardar]);
        $this->dispatch('guardar-datos-alumno', datos: $datosGuardar);

        $this->ultimoPedido = Pedido::with('detalles.producto')->find($pedido->id);
        $this->ultimoMetodoPago = $this->metodo_pago === 'transferencia' ? 'Transferencia Bancaria (Voucher verificado)' : 'Pago en Efectivo (En barra)';
        $this->ultimoVoucherUrl = $voucherUrl;
        $this->ultimoDetallePersonalizado = array_values($this->carrito);
        $this->tiempoEstimadoTotal = $this->tiempoEstimado;
        $this->correoConsulta = $this->correo_alumno;

        $this->carrito = [];
        $this->comprobante_pago = null;
        $this->confirmacionFinalAbierta = false;
        $this->vistaActual = 'confirmacion';
    }

    public function with(): array
    {
        $pedidosCliente = collect();
        if (!empty($this->correoConsulta)) {
            $pedidosCliente = Pedido::with('detalles.producto')
                ->where('correo_alumno', 'like', trim($this->correoConsulta))
                ->orderByDesc('created_at')
                ->get();
        }

        return [
            'productos' => Producto::where('categoria', $this->categoriaSeleccionada)
                                   ->where('disponible', true)
                                   ->get(),
            'pedidosCliente' => $pedidosCliente,
        ];
    }
};
?>

<div class="min-h-screen bg-[#4A2810] flex justify-center"
     x-data="{
        cargarDatosLocales() {
            const ultimo = localStorage.getItem('coffeely_ultimo_alumno');
            if (ultimo) {
                const d = JSON.parse(ultimo);
                if (d.rolUsuario) $wire.set('rolUsuario', d.rolUsuario === 'alumno' ? 'alumno' : 'personal');
                if (!$wire.matricula && d.matricula) $wire.set('matricula', d.matricula);
                if (!$wire.nombre_alumno && d.nombre_alumno) $wire.set('nombre_alumno', d.nombre_alumno);
                if (!$wire.correo_alumno && d.correo_alumno) {
                    $wire.set('correo_alumno', d.correo_alumno);
                    $wire.set('correoConsulta', d.correo_alumno);
                }
                if (d.carrera) $wire.set('carrera', d.carrera);
                if (d.semestre) $wire.set('semestre', d.semestre);
                if (!$wire.telefono && d.telefono) $wire.set('telefono', d.telefono);
            }
        },
        buscarPorMatriculaLocal(mat) {
            const registro = JSON.parse(localStorage.getItem('coffeely_directorio_alumnos') || '{}');
            const key = (mat || '').trim().toUpperCase();
            if (registro[key]) {
                const d = registro[key];
                $wire.set('nombre_alumno', d.nombre_alumno);
                $wire.set('correo_alumno', d.correo_alumno);
                $wire.set('carrera', d.carrera);
                $wire.set('semestre', d.semestre);
                $wire.set('telefono', d.telefono);
                $wire.set('autocompletadoActivo', true);
            }
        }
     }"
     x-init="cargarDatosLocales()"
     @buscar-matricula-local.window="buscarPorMatriculaLocal($event.detail.matricula)"
     @guardar-datos-alumno.window="
        const d = $event.detail.datos;
        localStorage.setItem('coffeely_ultimo_alumno', JSON.stringify(d));
        const dir = JSON.parse(localStorage.getItem('coffeely_directorio_alumnos') || '{}');
        if (d.matricula) {
            dir[d.matricula.trim().toUpperCase()] = d;
            localStorage.setItem('coffeely_directorio_alumnos', JSON.stringify(dir));
        }
     ">

    {{-- FONDO CAFECITO UNIFORME EN TODAS LAS PANTALLAS --}}
    <div class="w-full max-w-4xl bg-gradient-to-b from-[#6F3E1D] via-[#7B4622] to-[#593015] border-x-[14px] border-[#3D1F0A] shadow-2xl flex flex-col min-h-screen relative overflow-hidden">

        @if (!in_array($vistaActual, ['inicio', 'registro']))
            <nav class="relative z-10 flex items-center justify-between px-4 sm:px-6 py-3 border-b-2 border-[#3D1F0A] bg-[#FAF8F5] gap-2 print:hidden shadow-md">
                <div class="flex flex-wrap items-center gap-1.5 sm:gap-3 text-xs sm:text-sm font-bold">
                    <button wire:click="cambiarVista('inicio')"
                            class="px-2.5 py-1.5 rounded-md transition cursor-pointer text-zinc-700 hover:text-amber-600">
                        Inicio
                    </button>
                    <button wire:click="cambiarVista('menu', 'desayunos')"
                            class="px-2.5 py-1.5 rounded-md transition cursor-pointer {{ $vistaActual === 'menu' && $categoriaSeleccionada === 'desayunos' ? 'bg-amber-400 text-zinc-900 border border-zinc-800' : 'text-zinc-700 hover:text-amber-600' }}">
                        Desayunos
                    </button>
                    <button wire:click="cambiarVista('menu', 'snacks')"
                            class="px-2.5 py-1.5 rounded-md transition cursor-pointer {{ $vistaActual === 'menu' && $categoriaSeleccionada === 'snacks' ? 'bg-amber-400 text-zinc-900 border border-zinc-800' : 'text-zinc-700 hover:text-amber-600' }}">
                        Sabritas
                    </button>
                    <button wire:click="cambiarVista('menu', 'dulces')"
                            class="px-2.5 py-1.5 rounded-md transition cursor-pointer {{ $vistaActual === 'menu' && $categoriaSeleccionada === 'dulces' ? 'bg-amber-400 text-zinc-900 border border-zinc-800' : 'text-zinc-700 hover:text-amber-600' }}">
                        Dulces
                    </button>
                    <button wire:click="cambiarVista('menu', 'bebidas')"
                            class="px-2.5 py-1.5 rounded-md transition cursor-pointer {{ $vistaActual === 'menu' && $categoriaSeleccionada === 'bebidas' ? 'bg-amber-400 text-zinc-900 border border-zinc-800' : 'text-zinc-700 hover:text-amber-600' }}">
                        Refrescos
                    </button>
                    <button wire:click="cambiarVista('mis-pedidos')"
                            class="px-2.5 py-1.5 rounded-md transition cursor-pointer {{ $vistaActual === 'mis-pedidos' ? 'bg-[#8B4513] text-white' : 'text-[#8B4513] hover:bg-amber-100' }}">
                        📋 Mis Pedidos
                    </button>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button wire:click="cerrarSesionUsuario"
                            title="Cambiar usuario / Cerrar sesión"
                            class="px-2.5 py-1.5 rounded-lg border border-zinc-300 bg-white hover:bg-zinc-200 text-xs font-bold text-zinc-700 cursor-pointer">
                        👤 {{ Str::limit($nombre_alumno, 12) }}
                    </button>

                    <button wire:click="cambiarVista('carrito')"
                            class="relative flex items-center gap-1.5 px-3 py-1.5 rounded-lg border-2 cursor-pointer {{ in_array($vistaActual, ['carrito', 'datos', 'pago']) ? 'border-amber-500 bg-amber-100' : 'border-zinc-400 bg-white hover:border-amber-500' }} transition">
                        <span class="text-xl">🛒</span>
                        @if(count($carrito) > 0)
                            <span class="bg-orange-500 text-white text-xs font-bold px-2 py-0.5 rounded-full">
                                {{ array_sum(array_column($carrito, 'cantidad')) }}
                            </span>
                        @endif
                    </button>
                </div>
            </nav>
        @endif

        @if ($alertaAgregado)
            <div wire:key="toast-{{ $alertaAgregado['hora'] }}"
                 x-data="{ visible: true }"
                 x-init="setTimeout(() => { visible = false; $wire.cerrarAlertaAgregado(); }, 4500)"
                 x-show="visible"
                 x-transition
                 class="fixed bottom-6 right-6 z-50 max-w-sm w-full bg-white border-4 border-emerald-500 rounded-2xl shadow-2xl p-4 print:hidden">
                <div class="flex items-start gap-3">
                    <div class="w-11 h-11 rounded-full bg-emerald-500 text-white flex items-center justify-center text-2xl font-bold shrink-0 shadow">
                        ✓
                    </div>
                    <div class="flex-1">
                        <div class="flex justify-between items-start gap-2">
                            <h4 class="font-extrabold text-emerald-700 text-sm leading-tight">
                                {{ $alertaAgregado['frase'] }}
                            </h4>
                            <button wire:click="cerrarAlertaAgregado" class="text-zinc-400 hover:text-zinc-700 font-bold text-sm cursor-pointer">✕</button>
                        </div>
                        <p class="text-sm text-zinc-800 mt-1 font-semibold">
                            {{ $alertaAgregado['nombre'] }} <span class="text-zinc-500 font-normal">(x{{ $alertaAgregado['cantidad'] }})</span>
                        </p>
                        @if(!empty($alertaAgregado['nota']))
                            <p class="text-xs text-amber-800 bg-amber-100 px-2 py-0.5 rounded mt-1 inline-block">
                                📝 {{ $alertaAgregado['nota'] }}
                            </p>
                        @endif
                        <div class="mt-3 flex items-center gap-2">
                            <button wire:click="cambiarVista('carrito'); cerrarAlertaAgregado()"
                                    class="px-3.5 py-1.5 bg-amber-400 hover:bg-amber-500 text-zinc-900 font-extrabold text-xs rounded-full cursor-pointer transition shadow-xs">
                                Ver mi carrito →
                            </button>
                            <button wire:click="cerrarAlertaAgregado"
                                    class="px-3 py-1.5 bg-zinc-100 hover:bg-zinc-200 text-zinc-700 font-semibold text-xs rounded-full cursor-pointer transition">
                                Seguir eligiendo
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <main class="flex-1 flex flex-col relative">

            @if ($vistaActual === 'inicio')
                <div class="relative flex-1 flex flex-col items-center justify-between text-center px-6 py-12 overflow-hidden">
                    <div class="pointer-events-none absolute inset-0 overflow-hidden">
                        <div class="absolute -top-24 -left-24 w-80 h-80 bg-amber-400/15 rounded-full blur-3xl"></div>
                        <div class="absolute -bottom-24 -right-24 w-96 h-96 bg-orange-400/15 rounded-full blur-3xl"></div>
                        <div class="absolute inset-0 opacity-15" style="background-image: radial-gradient(#FDE68A 1px, transparent 1px); background-size: 26px 26px;"></div>
                    </div>

                    <div></div>

                    <div class="relative z-10 flex flex-col items-center max-w-2xl w-full">
                        <span class="px-3.5 py-1 mb-3 text-xs font-bold uppercase tracking-widest text-amber-950 bg-amber-300 rounded-full border border-amber-400">
                            Cafetería Universitaria · Pedidos Inteligentes sin Filas
                        </span>

                        <h1 class="text-6xl sm:text-8xl font-black text-white tracking-tight mb-2 lowercase drop-shadow-md">
                            coffeely
                        </h1>
                        <h2 class="text-2xl sm:text-3xl font-extrabold text-amber-100 mb-3">
                            Coffeely - Bienvenido
                        </h2>

                        <p class="text-amber-100/90 text-base sm:text-lg max-w-md mb-8 leading-relaxed">
                            Ordena tu desayuno favorito en segundos, personaliza tus ingredientes y recógelo sin hacer filas.
                        </p>

                        <div class="flex flex-col sm:flex-row items-center justify-center gap-4 w-full">
                            <button wire:click="entrarAlMenuDesdeInicio"
                                    class="w-68 py-4 px-6 bg-amber-400 hover:bg-amber-300 text-zinc-900 font-extrabold rounded-full text-base shadow-lg transition cursor-pointer flex items-center justify-center">
                                <span>Ingresar</span>
                            </button>

                            <a href="{{ route('cafeteria.admin') }}"
                               class="w-68 py-4 px-6 bg-white/95 hover:bg-amber-100 text-[#593015] border-2 border-amber-200 font-bold rounded-full text-base shadow-md transition flex items-center justify-center">
                                <span>Soy Cafetería (Pedidos)</span>
                            </a>
                        </div>

                        {{-- 3 TARJETAS ESTILO FOTO ARRIBA Y TEXTO DEBAJO (SIN EMOJIS) --}}
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 sm:gap-5 mt-12 w-full text-left">
                            <div class="bg-[#FAF8F5] rounded-xl overflow-hidden shadow-md border border-amber-200/80 flex flex-col">
                                <div class="w-full h-32 bg-amber-100 border-b border-amber-200 flex items-center justify-center overflow-hidden relative">
                                    <img src="{{ asset('images/sin-filas.jpg') }}"
                                         alt="Sin filas"
                                         onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                         class="w-full h-full object-cover">
                                    <div style="display:none;" class="w-full h-full items-center justify-center text-xs font-bold uppercase tracking-wider text-amber-800/70 px-3 text-center">
                                        Espacio para foto 1<br>(public/images/sin-filas.jpg)
                                    </div>
                                </div>
                                <div class="p-3.5">
                                    <strong class="block text-zinc-900 font-extrabold text-sm uppercase tracking-wide">Sin filas</strong>
                                    <span class="text-xs text-zinc-600">Tiempos exactos</span>
                                </div>
                            </div>

                            <div class="bg-[#FAF8F5] rounded-xl overflow-hidden shadow-md border border-amber-200/80 flex flex-col">
                                <div class="w-full h-32 bg-amber-100 border-b border-amber-200 flex items-center justify-center overflow-hidden relative">
                                    <img src="{{ asset('images/enfoque-sano.jpg') }}"
                                         alt="Enfoque sano"
                                         onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                         class="w-full h-full object-cover">
                                    <div style="display:none;" class="w-full h-full items-center justify-center text-xs font-bold uppercase tracking-wider text-amber-800/70 px-3 text-center">
                                        Espacio para foto 2<br>(public/images/enfoque-sano.jpg)
                                    </div>
                                </div>
                                <div class="p-3.5">
                                    <strong class="block text-zinc-900 font-extrabold text-sm uppercase tracking-wide">Enfoque sano</strong>
                                    <span class="text-xs text-zinc-600">Info nutricional</span>
                                </div>
                            </div>

                            <div class="bg-[#FAF8F5] rounded-xl overflow-hidden shadow-md border border-amber-200/80 flex flex-col">
                                <div class="w-full h-32 bg-amber-100 border-b border-amber-200 flex items-center justify-center overflow-hidden relative">
                                    <img src="{{ asset('images/a-tu-gusto.jpg') }}"
                                         alt="A tu gusto"
                                         onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                         class="w-full h-full object-cover">
                                    <div style="display:none;" class="w-full h-full items-center justify-center text-xs font-bold uppercase tracking-wider text-amber-800/70 px-3 text-center">
                                        Espacio para foto 3<br>(public/images/a-tu-gusto.jpg)
                                    </div>
                                </div>
                                <div class="p-3.5">
                                    <strong class="block text-zinc-900 font-extrabold text-sm uppercase tracking-wide">A tu gusto</strong>
                                    <span class="text-xs text-zinc-600">Personalizable</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="relative z-10 mt-10 pt-4 border-t border-amber-200/20 w-full max-w-md text-xs text-amber-100/80 space-y-1">
                        <p>
                            Al realizar un pedido aceptas nuestros
                            <button type="button" wire:click="$set('mostrarTerminos', true)"
                                    class="underline font-semibold text-amber-300 hover:text-white cursor-pointer">
                                Términos y Condiciones de Servicio
                            </button>.
                        </p>
                        <p class="text-[11px] text-amber-200/60">COFFEELY · Sistema Escalable de Cafetería Escolar</p>
                    </div>

                    @if ($mostrarTerminos)
                        <div class="fixed inset-0 z-50 bg-black/50 backdrop-blur-xs flex items-center justify-center p-4">
                            <div class="bg-[#FAF8F5] border-4 border-[#8B4513] rounded-2xl max-w-md w-full p-6 text-left shadow-2xl">
                                <div class="flex justify-between items-center border-b border-zinc-300 pb-3 mb-4">
                                    <h3 class="text-lg font-extrabold text-[#8B4513]">Términos y Condiciones</h3>
                                    <button wire:click="$set('mostrarTerminos', false)" class="text-zinc-500 hover:text-zinc-900 font-bold text-xl">✕</button>
                                </div>
                                <div class="space-y-2.5 text-sm text-zinc-700 leading-relaxed max-h-64 overflow-y-auto pr-1">
                                    <p><strong>1. Agilización de servicio:</strong> Plataforma diseñada para reducir tiempos de espera en cafetería mediante pedidos anticipados.</p>
                                    <p><strong>2. Veracidad de datos:</strong> El alumno o personal debe ingresar sus datos reales para identificar su orden.</p>
                                    <p><strong>3. Métodos de pago:</strong> Puedes pagar en efectivo al recoger en barra o mediante transferencia bancaria adjuntando tu comprobante oficial.</p>
                                </div>
                                <div class="mt-6 text-right">
                                    <button wire:click="$set('mostrarTerminos', false)"
                                            class="px-6 py-2 bg-amber-400 hover:bg-amber-500 text-zinc-900 font-bold rounded-full text-sm cursor-pointer">
                                        Entendido
                                    </button>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            {{-- PANTALLA DE REGISTRO / INICIO DE SESIÓN: ALUMNO O PERSONAL --}}
            @if ($vistaActual === 'registro')
                <div class="p-6 sm:p-10 max-w-xl mx-auto w-full flex-1 flex flex-col justify-center">
                    <div class="bg-[#FAF8F5] border-2 border-amber-300 rounded-2xl p-6 sm:p-8 shadow-2xl">
                        <div class="text-center mb-6">
                            <span class="px-3 py-1 text-xs font-extrabold uppercase tracking-wider text-amber-900 bg-amber-200 rounded-full">
                                Acceso al Menú Coffeely
                            </span>
                            <h2 class="text-2xl sm:text-3xl font-extrabold text-zinc-800 mt-3">Inicia sesión para ordenar</h2>
                            <p class="text-xs sm:text-sm text-zinc-600 mt-1">
                                Selecciona tu perfil y registra tus datos una sola vez para entrar al menú.
                            </p>
                        </div>

                        {{-- Selector de 2 roles: Alumno o Personal --}}
                        <div class="grid grid-cols-2 gap-3 mb-6">
                            <button type="button" wire:click="seleccionarRol('alumno')"
                                    class="py-2.5 px-4 rounded-full text-xs sm:text-sm font-extrabold border-2 transition cursor-pointer {{ $rolUsuario === 'alumno' ? 'bg-amber-400 text-zinc-900 border-zinc-800 shadow-xs' : 'bg-white text-zinc-700 border-zinc-300 hover:border-amber-400' }}">
                                🎓 Alumno
                            </button>
                            <button type="button" wire:click="seleccionarRol('personal')"
                                    class="py-2.5 px-4 rounded-full text-xs sm:text-sm font-extrabold border-2 transition cursor-pointer {{ $rolUsuario === 'personal' ? 'bg-amber-400 text-zinc-900 border-zinc-800 shadow-xs' : 'bg-white text-zinc-700 border-zinc-300 hover:border-amber-400' }}">
                                🪪 Personal
                            </button>
                        </div>

                        <form wire:submit="completarRegistroAcceso" class="space-y-4">
                            @if ($rolUsuario === 'alumno')
                                <div>
                                    <label class="block text-xs font-bold uppercase text-[#8B4513] mb-1 ml-2">Matrícula:</label>
                                    <div class="flex gap-2">
                                        <input type="text" wire:model="matricula" wire:change="buscarPorMatricula" placeholder="Ej. 21070045"
                                               class="flex-1 px-4 py-2 rounded-full border-2 border-amber-500 bg-white text-sm font-semibold focus:border-orange-500 focus:outline-none">
                                        <button type="button" wire:click="buscarPorMatricula"
                                                class="px-3.5 py-2 bg-amber-200 hover:bg-amber-300 text-amber-950 font-bold text-xs rounded-full cursor-pointer">
                                            Autocompletar
                                        </button>
                                    </div>
                                    @error('matricula') <p class="text-red-600 text-xs font-semibold mt-1 ml-2">{{ $message }}</p> @enderror
                                </div>
                            @endif

                            <div>
                                <label class="block text-xs font-bold uppercase text-zinc-700 mb-1 ml-2">Nombre completo:</label>
                                <input type="text" wire:model="nombre_alumno" placeholder="Tu nombre y apellidos"
                                       class="w-full px-4 py-2 rounded-full border-2 border-zinc-500 bg-white text-sm focus:border-orange-500 focus:outline-none">
                                @error('nombre_alumno') <p class="text-red-600 text-xs font-semibold mt-1 ml-2">{{ $message }}</p> @enderror
                            </div>

                            @if ($rolUsuario === 'alumno')
                                <div>
                                    <label class="block text-xs font-bold uppercase text-zinc-700 mb-1 ml-2">Correo institucional (.edu.mx):</label>
                                    <input type="email" wire:model="correo_alumno" placeholder="matricula@itsmotul.edu.mx"
                                           class="w-full px-4 py-2 rounded-full border-2 border-zinc-500 bg-white text-sm focus:border-orange-500 focus:outline-none">
                                    @error('correo_alumno') <p class="text-red-600 text-xs font-semibold mt-1 ml-2">{{ $message }}</p> @enderror
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-bold uppercase text-zinc-700 mb-1 ml-2">Carrera:</label>
                                        <select wire:model="carrera"
                                                class="w-full px-4 py-2 rounded-full border-2 border-zinc-500 bg-white text-sm focus:border-orange-500 focus:outline-none">
                                            <option>Ing. Sistemas</option>
                                            <option>Ing. Industrial</option>
                                            <option>Ing. Electromecánica</option>
                                            <option>Ing. Renovables</option>
                                            <option>Ing. Electrónica</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold uppercase text-zinc-700 mb-1 ml-2">Semestre:</label>
                                        <select wire:model="semestre"
                                                class="w-full px-4 py-2 rounded-full border-2 border-zinc-500 bg-white text-sm focus:border-orange-500 focus:outline-none">
                                            @for ($i = 1; $i <= 9; $i++)
                                                <option>{{ $i }}° Semestre</option>
                                            @endfor
                                        </select>
                                    </div>
                                </div>
                            @else
                                <div class="p-3 bg-amber-50 border border-amber-300 rounded-xl text-xs text-amber-900 font-semibold">
                                    ✓ Ingresando como <strong>PERSONAL</strong> (maestros, directivos, administrativos, limpieza, servicio social o personal escolar).
                                </div>
                            @endif

                            <div class="pt-3 flex flex-col sm:flex-row gap-2.5">
                                <button type="button" wire:click="cambiarVista('inicio')"
                                        class="sm:w-1/3 py-3 bg-white border-2 border-zinc-400 hover:bg-zinc-100 text-zinc-700 font-bold rounded-full text-sm cursor-pointer">
                                    ← Volver
                                </button>
                                <button type="submit"
                                        class="sm:w-2/3 py-3 bg-amber-400 hover:bg-amber-500 text-zinc-900 font-extrabold rounded-full text-base shadow-md cursor-pointer">
                                    Entrar al Menú →
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            @if ($vistaActual === 'menu')
                <div class="p-6 sm:p-10">
                    @php
                        $titulos = [
                            'desayunos' => 'Menú de desayunos',
                            'snacks' => 'Menú de sabritas',
                            'dulces' => 'Menú de dulces',
                            'bebidas' => 'Menú de refrescos',
                        ];
                    @endphp

                    <div class="text-center mb-8">
                        <h2 class="text-3xl font-extrabold text-white drop-shadow-sm">
                            {{ $titulos[$categoriaSeleccionada] ?? 'Menú' }}
                        </h2>
                        <p class="text-xs sm:text-sm text-amber-100/90 mt-1">
                            Consulta tiempos de preparación, información nutricional y personaliza tu orden antes de agregar.
                        </p>
                    </div>

                    <div class="space-y-5">
                        @foreach ($productos as $prod)
                            @php
                                $tiempoItem = match($prod->categoria) { 'desayunos' => '10-12 min', 'bebidas' => '2-3 min', default => '1-2 min' };
                                $infoNutri = match($prod->categoria) {
                                    'desayunos' => ['calorias' => '~340 kcal', 'etiqueta' => '🥗 Energía balanceada', 'color' => 'bg-emerald-100 text-emerald-800 border-emerald-300'],
                                    'bebidas'   => ['calorias' => '~110 kcal', 'etiqueta' => '💧 Hidratación rápida', 'color' => 'bg-sky-100 text-sky-800 border-sky-300'],
                                    'snacks'    => ['calorias' => '~160 kcal', 'etiqueta' => '⚡ Snack ligero', 'color' => 'bg-amber-100 text-amber-800 border-amber-300'],
                                    default     => ['calorias' => '~140 kcal', 'etiqueta' => '🍫 Antojo dulce', 'color' => 'bg-orange-100 text-orange-800 border-orange-300'],
                                };
                                $fotoProducto = $prod->imagen ?: (file_exists(public_path("images/productos/{$prod->id}.jpg")) ? asset("images/productos/{$prod->id}.jpg") : null);
                            @endphp

                            <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between p-4 bg-[#FAF8F5] border-2 border-amber-200 rounded-2xl shadow-lg gap-4">
                                <div class="space-y-2 flex-1">
                                    <div class="flex flex-wrap items-center gap-2 text-[11px] font-bold">
                                        <span class="px-2.5 py-0.5 rounded-full bg-white text-zinc-700 border border-zinc-300">
                                            ⏱ Prep: {{ $tiempoItem }}
                                        </span>
                                        <span class="px-2.5 py-0.5 rounded-full border {{ $infoNutri['color'] }}">
                                            {{ $infoNutri['etiqueta'] }} ({{ $infoNutri['calorias'] }})
                                        </span>
                                    </div>

                                    <h3 class="text-xl font-bold text-zinc-900">{{ $prod->nombre }}</h3>
                                    <p class="text-sm text-[#8B3A2B] leading-snug">{{ $prod->descripcion }}</p>
                                    <p class="text-emerald-600 font-extrabold text-lg">
                                        ${{ number_format($prod->precio, 2) }} MXN
                                    </p>

                                    <div class="pt-1">
                                        <input type="text"
                                               wire:model="notasProducto.{{ $prod->id }}"
                                               placeholder="Personalizar (ej. sin cebolla, extra salsa, bien frío...)"
                                               class="w-full max-w-md px-3 py-1.5 text-xs rounded-lg border border-zinc-300 bg-white focus:border-amber-500 focus:outline-none">
                                    </div>

                                    <div class="pt-1">
                                        <button wire:click="agregarAlPedido({{ $prod->id }})"
                                                class="px-5 py-2 bg-white border-[3px] border-orange-500 text-zinc-900 font-extrabold text-sm rounded-full hover:bg-orange-500 hover:text-white transition cursor-pointer">
                                            + Agregar pedido
                                        </button>
                                    </div>
                                </div>

                                <div class="w-full sm:w-44 h-36 border-2 border-amber-300 bg-amber-100/70 flex flex-col items-center justify-center text-amber-900/70 font-semibold text-xs shrink-0 overflow-hidden rounded-xl text-center">
                                    @if($fotoProducto)
                                        <img src="{{ $fotoProducto }}" alt="{{ $prod->nombre }}" class="w-full h-full object-cover">
                                    @else
                                        <span class="font-bold">Foto #{{ $prod->id }}</span>
                                        <span class="text-[10px] mt-0.5 px-2">Súbela en Admin o guarda <code>{{ $prod->id }}.jpg</code></span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($vistaActual === 'carrito')
                <div class="p-6 sm:p-10">
                    <div class="flex flex-wrap items-center justify-center gap-2 mb-6 text-xs font-extrabold">
                        <span class="px-3 py-1 rounded-full bg-amber-400 text-zinc-900 border border-zinc-800">1. Tu Carrito</span>
                        <span class="text-amber-200">→</span>
                        <span class="px-3 py-1 rounded-full bg-white/80 text-zinc-600">2. Tus Datos</span>
                        <span class="text-amber-200">→</span>
                        <span class="px-3 py-1 rounded-full bg-white/80 text-zinc-600">3. Método de Pago</span>
                    </div>

                    <h2 class="text-3xl font-extrabold text-center text-white mb-6 drop-shadow-sm">Resumen de tu Carrito</h2>

                    @if (empty($carrito))
                        <div class="text-center py-16 space-y-4 bg-[#FAF8F5] rounded-2xl border-2 border-amber-200 shadow-lg">
                            <p class="text-zinc-600 text-lg font-medium">Aún no has agregado productos a tu pedido.</p>
                            <button wire:click="cambiarVista('menu', 'desayunos')"
                                    class="px-6 py-2.5 bg-amber-400 text-zinc-900 font-bold rounded-full hover:bg-amber-500 cursor-pointer">
                                Explorar el menú
                            </button>
                        </div>
                    @else
                        <div class="divide-y-2 divide-zinc-300 border-2 border-amber-200 bg-[#FAF8F5] mb-6 rounded-2xl overflow-hidden shadow-lg">
                            @foreach ($carrito as $clave => $item)
                                <div class="flex items-center justify-between p-4 gap-4">
                                    <div class="flex items-center gap-4">
                                        <div class="w-16 h-14 border border-zinc-400 bg-zinc-100 flex items-center justify-center text-xs text-zinc-500 shrink-0 overflow-hidden rounded-lg">
                                            @if($item['imagen'])
                                                <img src="{{ $item['imagen'] }}" class="w-full h-full object-cover">
                                            @else
                                                Foto
                                            @endif
                                        </div>
                                        <div>
                                            <h4 class="font-bold text-zinc-900">{{ $item['nombre'] }}</h4>
                                            @if(!empty($item['nota']))
                                                <p class="text-xs text-amber-800 font-semibold">📝 {{ $item['nota'] }}</p>
                                            @endif
                                            <p class="text-emerald-600 font-bold text-sm">
                                                ${{ number_format($item['precio'], 2) }} MXN c/u ·
                                                <span class="text-zinc-700">Subtotal: ${{ number_format($item['precio'] * $item['cantidad'], 2) }}</span>
                                            </p>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-3">
                                        <button wire:click="cambiarCantidad('{{ $clave }}', -1)"
                                                class="w-8 h-8 rounded-full border-2 border-zinc-600 flex items-center justify-center font-bold text-zinc-700 hover:bg-zinc-200 cursor-pointer">
                                            -
                                        </button>
                                        <span class="font-bold text-base w-5 text-center">{{ $item['cantidad'] }}</span>
                                        <button wire:click="cambiarCantidad('{{ $clave }}', 1)"
                                                class="w-8 h-8 rounded-full border-2 border-zinc-600 flex items-center justify-center font-bold text-zinc-700 hover:bg-zinc-200 cursor-pointer">
                                            +
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="bg-[#FAF8F5] border-2 border-amber-200 rounded-2xl p-4 mb-6 flex flex-wrap justify-between items-center gap-2 shadow-md">
                            <div class="text-sm text-zinc-600">
                                ⏱ Tiempo estimado de preparación: <strong class="text-zinc-900">~{{ $this->tiempoEstimado }} minutos</strong>
                            </div>
                            <div class="text-xl font-extrabold">
                                <span class="text-zinc-700 mr-2">Total:</span>
                                <span class="text-[#8B3A2B]">$ {{ number_format($this->total, 2) }} MXN</span>
                            </div>
                        </div>

                        <div class="bg-amber-100 border-2 border-amber-400 rounded-2xl p-6 text-center space-y-4 shadow-lg">
                            <div class="space-y-1.5 max-w-xl mx-auto">
                                <span class="inline-block px-3 py-0.5 bg-amber-300 text-amber-950 text-xs font-extrabold rounded-full">
                                    💡 Sugerencia Coffeely
                                </span>
                                <h3 class="text-lg sm:text-xl font-extrabold text-[#8B4513]">
                                    ¡Qué buena elección llevas hasta ahora! ¿No se te antoja algo más para acompañar tu pedido?
                                </h3>
                                <p class="text-sm text-zinc-700 font-medium">
                                    (Unas Sabritas, un dulce o algo frío para tomar)
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                                <button type="button" wire:click="cambiarVista('menu', 'snacks')"
                                        class="px-4 py-2 bg-white hover:bg-amber-50 text-zinc-800 border border-amber-500 font-bold rounded-full text-xs cursor-pointer transition">
                                    🥔 Ver Sabritas
                                </button>
                                <button type="button" wire:click="cambiarVista('menu', 'dulces')"
                                        class="px-4 py-2 bg-white hover:bg-amber-50 text-zinc-800 border border-amber-500 font-bold rounded-full text-xs cursor-pointer transition">
                                    🍬 Ver Dulces
                                </button>
                                <button type="button" wire:click="cambiarVista('menu', 'bebidas')"
                                        class="px-4 py-2 bg-white hover:bg-amber-50 text-zinc-800 border border-amber-500 font-bold rounded-full text-xs cursor-pointer transition">
                                    🥤 Ver Refrescos
                                </button>
                            </div>

                            <div class="flex flex-col sm:flex-row items-center justify-center gap-3 pt-2 border-t border-amber-300/70">
                                <button type="button"
                                        wire:click="cambiarVista('menu', 'desayunos')"
                                        class="w-full sm:w-auto px-6 py-3 bg-white hover:bg-zinc-100 text-[#8B4513] border-2 border-[#8B4513] font-bold rounded-full text-sm transition cursor-pointer">
                                    ← Regresar al menú
                                </button>

                                <button type="button"
                                        wire:click="cambiarVista('datos')"
                                        class="w-full sm:w-auto px-8 py-3 bg-amber-400 hover:bg-amber-500 text-zinc-900 font-extrabold rounded-full text-sm shadow-md transition cursor-pointer">
                                    Continuar al llenado de datos →
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            {{-- PASO 2 AL COMPRAR: SOLO PIDE NOMBRE Y TELÉFONO PARA ENVIAR EL VOUCHER --}}
            @if ($vistaActual === 'datos')
                <div class="p-6 sm:p-10">
                    <div class="flex flex-wrap items-center justify-center gap-2 mb-6 text-xs font-extrabold">
                        <button wire:click="cambiarVista('carrito')" class="px-3 py-1 rounded-full bg-white/85 text-zinc-700 hover:bg-white cursor-pointer">
                            1. Tu Carrito
                        </button>
                        <span class="text-amber-200">→</span>
                        <span class="px-3 py-1 rounded-full bg-amber-400 text-zinc-900 border border-zinc-800">2. Tus Datos</span>
                        <span class="text-amber-200">→</span>
                        <span class="px-3 py-1 rounded-full bg-white/80 text-zinc-600">3. Método de Pago</span>
                    </div>

                    <div class="bg-[#FAF8F5] border-2 border-amber-300 rounded-2xl p-6 sm:p-8 max-w-xl mx-auto shadow-2xl">
                        <h2 class="text-2xl sm:text-3xl font-bold text-center text-zinc-800 mb-2">Confirmar Contacto para Voucher</h2>
                        <p class="text-center text-sm text-zinc-600 mb-6">
                            Tu sesión ya está iniciada como <strong>{{ ucfirst($rolUsuario) }}</strong>. Solo ingresa tu teléfono para enviarte tu voucher.
                        </p>

                        <form wire:submit="irAMetodoPago" class="border-t-4 border-orange-500 pt-5 space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                                <label class="w-44 font-semibold text-zinc-800">Nombre:</label>
                                <input type="text" wire:model="nombre_alumno" placeholder="Tu nombre"
                                       class="flex-1 px-4 py-2 rounded-full border-2 border-zinc-500 bg-white focus:border-orange-500 focus:outline-none">
                            </div>
                            @error('nombre_alumno') <p class="text-red-600 text-xs sm:ml-44 font-semibold">{{ $message }}</p> @enderror

                            <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                                <label class="w-44 font-bold text-[#8B4513]">Teléfono (Voucher):</label>
                                <input type="text" wire:model="telefono" placeholder="Ej. 9991234567"
                                       class="flex-1 px-4 py-2 rounded-full border-2 border-amber-500 bg-white font-semibold focus:border-orange-500 focus:outline-none">
                            </div>
                            @error('telefono') <p class="text-red-600 text-xs sm:ml-44 font-semibold">{{ $message }}</p> @enderror

                            <div class="border-t-4 border-orange-500 pt-4 mt-4">
                                <div class="flex justify-between items-center text-xl font-bold mb-5 px-2">
                                    <span class="text-zinc-700">Total de tu orden</span>
                                    <span class="text-[#8B3A2B]">$ {{ number_format($this->total, 2) }} MXN</span>
                                </div>

                                <div class="flex flex-col sm:flex-row gap-3">
                                    <button type="button" wire:click="cambiarVista('carrito')"
                                            class="sm:w-1/3 py-3.5 bg-white border-2 border-zinc-500 hover:bg-zinc-100 text-zinc-800 font-bold rounded-full text-base transition cursor-pointer">
                                        ← Volver
                                    </button>

                                    <button type="submit"
                                            class="sm:w-2/3 py-3.5 bg-amber-400 hover:bg-amber-500 text-zinc-900 font-extrabold rounded-full text-lg shadow-md transition cursor-pointer">
                                        Elegir método de pago →
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            @if ($vistaActual === 'pago')
                <div class="p-6 sm:p-10">
                    <div class="flex flex-wrap items-center justify-center gap-2 mb-6 text-xs font-extrabold">
                        <button wire:click="cambiarVista('carrito')" class="px-3 py-1 rounded-full bg-white/85 text-zinc-700 hover:bg-white cursor-pointer">
                            1. Tu Carrito
                        </button>
                        <span class="text-amber-200">→</span>
                        <button wire:click="cambiarVista('datos')" class="px-3 py-1 rounded-full bg-white/85 text-zinc-700 hover:bg-white cursor-pointer">
                            2. Tus Datos
                        </button>
                        <span class="text-amber-200">→</span>
                        <span class="px-3 py-1 rounded-full bg-amber-400 text-zinc-900 border border-zinc-800">3. Método de Pago</span>
                    </div>

                    <h2 class="text-3xl font-extrabold text-center text-white mb-2 drop-shadow-sm">Método de Pago</h2>
                    <p class="text-center text-sm text-amber-100 mb-6">
                        Selecciona cómo deseas liquidar tu orden por <strong class="text-amber-300">${{ number_format($this->total, 2) }} MXN</strong>.
                    </p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
                        <button type="button"
                                wire:click="$set('metodo_pago', 'efectivo')"
                                class="p-5 rounded-2xl border-2 text-left transition cursor-pointer flex items-start gap-3 {{ $metodo_pago === 'efectivo' ? 'border-emerald-500 bg-emerald-50 shadow-lg' : 'border-amber-200 bg-[#FAF8F5] hover:border-amber-400' }}">
                            <span class="text-3xl">💵</span>
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="font-extrabold text-zinc-900 text-base">Opción A: Pago en Efectivo</h3>
                                    @if($metodo_pago === 'efectivo')
                                        <span class="text-xs bg-emerald-600 text-white px-2 py-0.5 rounded-full font-bold">Activo</span>
                                    @endif
                                </div>
                                <p class="text-xs text-zinc-600 mt-1">
                                    Pagas directamente en la barra/ventanilla de la cafetería al recoger tu pedido.
                                </p>
                            </div>
                        </button>

                        <button type="button"
                                wire:click="$set('metodo_pago', 'transferencia')"
                                class="p-5 rounded-2xl border-2 text-left transition cursor-pointer flex items-start gap-3 {{ $metodo_pago === 'transferencia' ? 'border-emerald-500 bg-emerald-50 shadow-lg' : 'border-amber-200 bg-[#FAF8F5] hover:border-amber-400' }}">
                            <span class="text-3xl">🏦</span>
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="font-extrabold text-zinc-900 text-base">Opción B: Transferencia</h3>
                                    @if($metodo_pago === 'transferencia')
                                        <span class="text-xs bg-emerald-600 text-white px-2 py-0.5 rounded-full font-bold">Activo</span>
                                    @endif
                                </div>
                                <p class="text-xs text-zinc-600 mt-1">
                                    Realiza tu transferencia SPEI y adjunta la captura o PDF de tu comprobante.
                                </p>
                            </div>
                        </button>
                    </div>

                    @if ($metodo_pago === 'efectivo')
                        <div class="bg-[#FAF8F5] border-2 border-amber-200 rounded-2xl p-5 mb-6 text-sm text-zinc-700 space-y-2 shadow-md">
                            <p class="font-bold text-zinc-900 text-base">✓ Pago en ventanilla seleccionado</p>
                            <p>Prepara el monto exacto de <strong>${{ number_format($this->total, 2) }} MXN</strong> para agilizar tu entrega en barra.</p>
                        </div>
                    @else
                        <div class="bg-[#FAF8F5] border-2 border-amber-300 rounded-2xl p-5 mb-6 space-y-4 shadow-lg">
                            <div class="border-b border-zinc-200 pb-3">
                                <span class="text-xs font-extrabold uppercase tracking-wider text-[#8B4513]">Datos Bancarios de la Cafetería</span>
                                <div class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm bg-amber-50 p-3.5 rounded-xl border border-amber-300">
                                    <div>
                                        <span class="text-xs text-zinc-500 block">Banco receptor:</span>
                                        <strong class="text-zinc-900">BBVA México</strong>
                                    </div>
                                    <div>
                                        <span class="text-xs text-zinc-500 block">Propietario de la cuenta:</span>
                                        <strong class="text-zinc-900">Cafetería Universitaria Coffeely</strong>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <span class="text-xs text-zinc-500 block">CLABE Interbancaria (18 dígitos):</span>
                                        <strong class="text-base text-[#8B3A2B] font-mono tracking-wider select-all">0129 1001 5489 2345 67</strong>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <span class="text-xs text-zinc-500 block">Concepto de pago sugerido:</span>
                                        <strong class="text-zinc-800">Pedido {{ $matricula }}</strong>
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-2">
                                <label class="block text-sm font-extrabold text-zinc-900">
                                    📎 Adjuntar comprobante / voucher de transferencia (Obligatorio):
                                </label>
                                <p class="text-xs text-zinc-500">
                                    Sube la captura de pantalla o PDF emitido por tu app bancaria (Máx. 5 MB).
                                </p>

                                <input type="file"
                                       wire:model="comprobante_pago"
                                       accept=".jpg,.jpeg,.png,.webp,.pdf"
                                       class="block w-full text-sm text-zinc-700 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-extrabold file:bg-amber-400 file:text-zinc-900 hover:file:bg-amber-500 cursor-pointer border-2 border-dashed border-zinc-400 rounded-xl p-2 bg-white">

                                <div wire:loading wire:target="comprobante_pago" class="text-xs font-bold text-amber-700">
                                    ⏳ Subiendo comprobante, espera un momento...
                                </div>

                                @if ($comprobante_pago)
                                    <div class="p-2.5 bg-emerald-50 border border-emerald-400 rounded-xl text-xs text-emerald-800 font-bold flex items-center justify-between">
                                        <span>✓ Archivo cargado: {{ $comprobante_pago->getClientOriginalName() }}</span>
                                    </div>
                                @endif

                                @error('comprobante_pago')
                                    <p class="text-red-600 text-xs font-bold">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    @endif

                    <div class="flex flex-col sm:flex-row gap-3">
                        <button type="button" wire:click="cambiarVista('datos')"
                                class="sm:w-1/3 py-3.5 bg-white border-2 border-amber-200 hover:bg-amber-100 text-[#593015] font-bold rounded-full text-base transition cursor-pointer">
                            ← Volver a datos
                        </button>

                        <button type="button" wire:click="validarYConfirmarPago"
                                class="sm:w-2/3 py-3.5 bg-emerald-500 hover:bg-emerald-600 text-white font-extrabold rounded-full text-lg shadow-lg transition cursor-pointer">
                            Confirmar pedido →
                        </button>
                    </div>

                    @if ($confirmacionFinalAbierta)
                        <div class="fixed inset-0 z-50 bg-black/60 backdrop-blur-xs flex items-center justify-center p-4">
                            <div class="bg-[#FAF8F5] border-4 border-[#8B4513] rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
                                <div class="text-center space-y-1">
                                    <span class="inline-block px-3 py-1 bg-amber-200 text-amber-900 text-xs font-extrabold rounded-full uppercase">
                                        Última verificación
                                    </span>
                                    <h3 class="text-2xl font-extrabold text-zinc-900">¿Enviar pedido a cocina?</h3>
                                    <p class="text-sm text-zinc-600">
                                        Confirma que tus productos y método de pago son correctos.
                                    </p>
                                </div>

                                <div class="bg-white border-2 border-zinc-300 rounded-xl p-4 space-y-2 text-sm">
                                    <div class="flex justify-between">
                                        <span class="text-zinc-500">Cliente:</span>
                                        <strong class="text-zinc-900">{{ $nombre_alumno }} ({{ ucfirst($rolUsuario) }})</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-zinc-500">Teléfono voucher:</span>
                                        <strong class="text-zinc-900">{{ $telefono }}</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-zinc-500">Método de pago:</span>
                                        <strong class="text-zinc-900">{{ $metodo_pago === 'transferencia' ? 'Transferencia (Voucher listo)' : 'Efectivo en barra' }}</strong>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-zinc-500">Entrega estimada:</span>
                                        <strong class="text-[#8B4513]">~{{ $this->tiempoEstimado }} min</strong>
                                    </div>
                                    <div class="border-t border-zinc-300 pt-2 flex justify-between text-base font-extrabold text-emerald-700">
                                        <span>Total a pagar:</span>
                                        <span>${{ number_format($this->total, 2) }} MXN</span>
                                    </div>
                                </div>

                                <div class="flex flex-col sm:flex-row gap-2.5 pt-2">
                                    <button type="button"
                                            wire:click="$set('confirmacionFinalAbierta', false)"
                                            class="w-full sm:w-1/2 py-2.5 bg-white hover:bg-zinc-100 border-2 border-zinc-400 text-zinc-700 font-bold rounded-full text-sm cursor-pointer">
                                        Revisar de nuevo
                                    </button>
                                    <button type="button"
                                            wire:click="confirmarPedidoDefinitivo"
                                            class="w-full sm:w-1/2 py-2.5 bg-emerald-500 hover:bg-emerald-600 text-white font-extrabold rounded-full text-sm shadow-md cursor-pointer">
                                        ✓ Confirmar pedido
                                    </button>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            @if ($vistaActual === 'confirmacion' && $ultimoPedido)
                @php
                    $horaPedido = $ultimoPedido->created_at->timezone('America/Merida');
                    $horaEntrega = $horaPedido->copy()->addMinutes($tiempoEstimadoTotal);
                @endphp
                <div class="max-w-lg mx-auto p-6 sm:py-10 w-full">
                    <div class="flex flex-col items-center text-center mb-6">
                        <div class="w-16 h-16 bg-emerald-500 text-white rounded-full flex items-center justify-center text-4xl font-bold shadow-lg mb-3">
                            ✓
                        </div>
                        <h2 class="text-2xl sm:text-3xl font-extrabold text-white leading-tight drop-shadow-sm">
                            ¡Gracias por tu compra en Coffeely!
                        </h2>
                        <p class="text-base text-amber-200 font-bold mt-1">
                            Tu pedido se está preparando con mucho gusto.
                        </p>
                        <span class="mt-2 px-3 py-0.5 bg-amber-300 text-amber-950 text-xs font-extrabold rounded-full">
                            Folio de Ticket #{{ str_pad($ultimoPedido->id, 4, '0', STR_PAD_LEFT) }}
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-3 mb-5">
                        <div class="bg-[#FAF8F5] border-2 border-amber-200 rounded-2xl p-3.5 text-center shadow">
                            <p class="text-[11px] font-bold uppercase text-zinc-500">Hora de orden</p>
                            <p class="text-xl font-extrabold text-zinc-900 mt-0.5">{{ $horaPedido->format('h:i A') }}</p>
                        </div>
                        <div class="bg-amber-100 border-2 border-amber-400 rounded-2xl p-3.5 text-center shadow">
                            <p class="text-[11px] font-bold uppercase text-amber-900">Hora de entrega</p>
                            <p class="text-xl font-extrabold text-[#8B4513] mt-0.5">{{ $horaEntrega->format('h:i A') }}</p>
                            <p class="text-[11px] text-amber-900">(~{{ $tiempoEstimadoTotal }} min en barra)</p>
                        </div>
                    </div>

                    <div class="bg-[#FAF8F5] border-2 border-amber-200 rounded-2xl p-5 mb-6 space-y-3 shadow-lg">
                        <div class="border-b border-dashed border-zinc-300 pb-2 text-xs text-zinc-500 flex justify-between">
                            <span>DETALLE DE PRODUCTOS</span>
                            <span>SUBTOTAL</span>
                        </div>

                        <div class="space-y-2.5 text-base font-medium text-zinc-800">
                            @if(!empty($ultimoDetallePersonalizado))
                                @foreach ($ultimoDetallePersonalizado as $item)
                                    <div>
                                        <div class="flex justify-between">
                                            <span><strong>{{ $item['cantidad'] }}x</strong> {{ $item['nombre'] }}</span>
                                            <span class="font-bold">$ {{ number_format($item['precio'] * $item['cantidad'], 2) }} MXN</span>
                                        </div>
                                        @if(!empty($item['nota']))
                                            <p class="text-xs text-amber-800 ml-5">↳ {{ $item['nota'] }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            @else
                                @foreach ($ultimoPedido->detalles as $det)
                                    <div class="flex justify-between">
                                        <span><strong>{{ $det->cantidad }}x</strong> {{ $det->producto->nombre }}</span>
                                        <span class="font-bold">$ {{ number_format($det->subtotal, 2) }} MXN</span>
                                    </div>
                                @endforeach
                            @endif
                        </div>

                        <div class="border-t-2 border-zinc-800 pt-3 flex justify-between text-xl font-extrabold text-zinc-900">
                            <span>Monto Total</span>
                            <span>$ {{ number_format($ultimoPedido->total, 2) }} MXN</span>
                        </div>

                        <div class="bg-white rounded-xl p-3 text-xs text-zinc-700 space-y-1 border border-zinc-200">
                            <p><strong>Método de pago:</strong> <span class="text-emerald-700 font-bold">{{ $ultimoMetodoPago }}</span></p>
                            @if($ultimoVoucherUrl)
                                <p>
                                    <strong>Comprobante adjunto:</strong>
                                    <a href="{{ $ultimoVoucherUrl }}" target="_blank" class="underline text-[#8B4513] font-bold">Ver voucher enviado ↗</a>
                                </p>
                            @endif
                        </div>

                        <div class="border-t border-zinc-200 pt-3 text-sm text-zinc-700 space-y-0.5 font-medium">
                            <p><strong>Cliente:</strong> {{ $ultimoPedido->nombre_alumno }} @if($matricula) ({{ $matricula }}) @endif</p>
                            <p class="text-xs">{{ $ultimoPedido->carrera }} · Tel. Voucher: {{ $ultimoPedido->telefono }}</p>
                        </div>
                    </div>

                    <div class="space-y-2.5 text-center print:hidden">
                        <button type="button" onclick="window.print()"
                                class="w-full py-3 bg-white hover:bg-zinc-100 border-2 border-amber-200 text-zinc-900 font-extrabold rounded-full text-sm transition cursor-pointer shadow">
                            🖨️ Imprimir / Guardar Ticket en PDF
                        </button>

                        <button wire:click="cambiarVista('mis-pedidos')"
                                class="w-full py-3 bg-[#3D1F0A] hover:bg-black text-white font-extrabold rounded-full text-sm shadow-md transition cursor-pointer border border-amber-400/50">
                            📋 Ver seguimiento de mi pedido
                        </button>

                        <button wire:click="cambiarVista('menu', 'desayunos')"
                                class="w-full py-3 bg-amber-400 hover:bg-amber-300 text-zinc-900 font-extrabold rounded-full text-sm shadow-md transition cursor-pointer">
                            ← Regresar al Menú / Hacer otro pedido
                        </button>
                    </div>
                </div>
            @endif

            @if ($vistaActual === 'mis-pedidos')
                <div class="p-6 sm:p-10">
                    <h2 class="text-3xl font-extrabold text-center text-white mb-2 drop-shadow-sm">Mis Pedidos</h2>
                    <p class="text-center text-sm text-amber-100 mb-6">
                        Aquí puedes consultar el estado de preparación, hora de entrega y detalle de tus órdenes.
                    </p>

                    <div class="max-w-md mx-auto mb-8">
                        <label class="block text-xs font-bold uppercase text-amber-200 mb-1.5 ml-2">Tu correo registrado:</label>
                        <input type="email" wire:model.live.debounce.400ms="correoConsulta"
                               placeholder="matricula@itsmotul.edu.mx"
                               class="w-full px-4 py-2.5 rounded-full border-2 border-amber-300 bg-[#FAF8F5] text-sm focus:border-amber-500 focus:outline-none shadow">
                    </div>

                    @if (empty($correoConsulta))
                        <div class="text-center py-10 bg-[#FAF8F5] border-2 border-amber-200 rounded-2xl shadow-lg">
                            <p class="text-zinc-600 text-sm">Ingresa tu correo arriba para consultar tus pedidos.</p>
                        </div>
                    @elseif ($pedidosCliente->isEmpty())
                        <div class="text-center py-10 bg-[#FAF8F5] border-2 border-amber-200 rounded-2xl space-y-3 shadow-lg">
                            <p class="text-zinc-600 text-base">No encontramos pedidos registrados con <strong>{{ $correoConsulta }}</strong>.</p>
                            <button wire:click="cambiarVista('menu', 'desayunos')"
                                    class="px-5 py-2 bg-amber-400 hover:bg-amber-500 text-zinc-900 font-bold rounded-full text-sm cursor-pointer">
                                Hacer mi primer pedido
                            </button>
                        </div>
                    @else
                        <div class="space-y-4">
                            @foreach ($pedidosCliente as $ped)
                                @php
                                    $horaPed = $ped->created_at->timezone('America/Merida');
                                    $horaEnt = $horaPed->copy()->addMinutes(15);
                                    $estado = $ped->estatus ?? $ped->estado ?? 'pendiente';
                                @endphp
                                <div class="bg-[#FAF8F5] border-2 border-amber-200 rounded-2xl p-5 shadow-lg space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 pb-3">
                                        <div>
                                            <span class="text-xs font-bold uppercase text-zinc-400">Ticket #{{ str_pad($ped->id, 4, '0', STR_PAD_LEFT) }}</span>
                                            <h3 class="font-extrabold text-zinc-900 text-lg">{{ $ped->nombre_alumno }}</h3>
                                        </div>

                                        <span class="px-3.5 py-1 rounded-full text-xs font-extrabold uppercase
                                            {{ $estado === 'listo' || $estado === 'entregado' ? 'bg-emerald-100 text-emerald-800 border border-emerald-400' : 'bg-amber-100 text-amber-800 border border-amber-400' }}">
                                            {{ $estado === 'listo' ? '✓ Listo para recoger' : ($estado === 'entregado' ? '✓ Entregado' : '⏳ En preparación') }}
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-2 gap-2 text-xs bg-white p-3 rounded-xl border border-zinc-200">
                                        <div>
                                            <span class="text-zinc-500 block">Hora del pedido:</span>
                                            <strong class="text-zinc-900 text-sm">{{ $horaPed->format('d/m/Y · h:i A') }}</strong>
                                        </div>
                                        <div>
                                            <span class="text-zinc-500 block">Entrega estimada:</span>
                                            <strong class="text-[#8B4513] text-sm">{{ $horaEnt->format('h:i A') }}</strong>
                                        </div>
                                    </div>

                                    <div class="space-y-1 text-sm text-zinc-700">
                                        @foreach ($ped->detalles as $det)
                                            <div class="flex justify-between">
                                                <span>{{ $det->cantidad }}x {{ $det->producto->nombre ?? 'Producto' }}</span>
                                                <span class="font-semibold">${{ number_format($det->subtotal, 2) }} MXN</span>
                                            </div>
                                        @endforeach
                                    </div>

                                    <div class="border-t border-zinc-200 pt-2 flex justify-between items-center font-extrabold text-base">
                                        <span class="text-zinc-700">Monto Total</span>
                                        <span class="text-emerald-700">${{ number_format($ped->total, 2) }} MXN</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

        </main>
    </div>
</div>
