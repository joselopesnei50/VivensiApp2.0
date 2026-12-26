<?php

namespace App\Http\Controllers;

use App\Services\Push\PushCategories;
use Illuminate\Http\Request;

/** Liga e desliga cada tipo de aviso no celular. */
class PushPreferencesController extends Controller
{
    public function update(Request $request)
    {
        $user = $request->user();
        $keys = array_keys(PushCategories::forUser($user));
        $data = $request->validate([
            'category' => ['required', 'string', 'in:'.implode(',', $keys)],
            'on' => ['required', 'boolean'],
        ]);
        $prefs = $user->push_prefs ?? [];
        $prefs[$data['category']] = (bool) $data['on'];
        $user->forceFill(['push_prefs' => $prefs])->save();

        return response()->json(['ok' => true, 'prefs' => $prefs]);
    }
}
