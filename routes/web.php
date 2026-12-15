<?php

use Illuminate\Support\Facades\Route;

Route::livewire('/', 'menu-coffeely')->name('home');

Route::livewire('/cafeteria/admin', 'admin-cafeteria')
    ->middleware(['auth'])
    ->name('cafeteria.admin');

require __DIR__.'/auth.php';

use Illuminate\Http\Request;
use App\Models\Producto;

Route::post('/cafeteria/producto/{id}/foto', function (Request $request, $id) {
    $producto = Producto::findOrFail($id);

    if ($request->hasFile('foto')) {
        $archivo = $request->file('foto');
        $ext = strtolower($archivo->getClientOriginalExtension());

        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            return back()->with('status', 'Error: Solo se permiten imágenes JPG, JPEG, PNG o WEBP.');
        }

        if (!file_exists(public_path('images/productos'))) {
            mkdir(public_path('images/productos'), 0777, true);
        }

        $nombreArchivo = 'prod_' . $producto->id . '_' . time() . '.' . $ext;
        $archivo->move(public_path('images/productos'), $nombreArchivo);

        $producto->update([
            'imagen' => '/images/productos/' . $nombreArchivo,
        ]);
    }

    return back()->with('status', '¡Foto actualizada correctamente!');
})->name('cafeteria.producto.foto');

use Illuminate\Support\Facades\DB;

Route::get('/cafeteria/corte/{id}/pdf', function ($id) {
    $corte = DB::table('cortes_caja')->where('id', $id)->firstOrFail();
    $productos = json_decode($corte->resumen_productos, true) ?? [];
    $pedidos = json_decode($corte->detalle_pedidos, true) ?? [];

    return view('pdf.corte-caja', compact('corte', 'productos', 'pedidos'));
})->name('cafeteria.corte.pdf');
