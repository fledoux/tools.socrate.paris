<?php

namespace App\Http\Controllers;

use App\Models\XeroxProduct;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class XeroxCatalogController extends Controller
{
    public function index(): View
    {
        return view('xerox-catalog', [
            'product' => new XeroxProduct,
            'products' => XeroxProduct::query()->orderBy('name')->orderBy('reference')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->saveProduct($request, new XeroxProduct);

        return to_route('xerox-catalog.index')->with('status', 'Le consommable a été ajouté.');
    }

    public function edit(XeroxProduct $product): View
    {
        return view('xerox-catalog', ['product' => $product]);
    }

    public function update(Request $request, XeroxProduct $product): RedirectResponse
    {
        $this->saveProduct($request, $product);

        return to_route('xerox-catalog.index')->with('status', 'Le consommable a été modifié.');
    }

    public function destroy(XeroxProduct $product): RedirectResponse
    {
        $product->delete();

        return to_route('xerox-catalog.index')->with('status', 'Le consommable a été retiré du catalogue.');
    }

    private function saveProduct(Request $request, XeroxProduct $product): void
    {
        $uniqueReference = Rule::unique(XeroxProduct::class, 'reference');
        if ($product->exists) {
            $uniqueReference->ignore($product);
        }

        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100', $uniqueReference],
            'name' => ['required', 'string', 'max:200'],
        ], [
            'required' => 'Le champ :attribute est obligatoire.',
            'string' => 'Le champ :attribute doit contenir du texte.',
            'max' => 'Le champ :attribute est limité à :max caractères.',
            'reference.unique' => 'Cette référence existe déjà dans le catalogue.',
        ], ['reference' => 'référence', 'name' => 'nom du consommable']);

        try {
            $product->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['reference' => 'Cette référence existe déjà dans le catalogue.']);
        }
    }
}
