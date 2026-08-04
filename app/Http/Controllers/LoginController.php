<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function index(Request $request, $erro = null)
    {
        $mensagem = '';

        if ($erro == 1) {
            $mensagem = 'Usuário e ou senha não existe';
        }

        if ($erro == 2) {
            $mensagem = 'Necessario realizar login pra ter acesso a página';
        }

        return view('site.login', ['titulo' => 'Login', 'erro' => $mensagem]);
    }

    public function autenticar(Request $request)
    {
        $regras = [
            'usuario' => 'required|email',
            'senha' => 'required'
        ];

        $feedback = [
            'usuario.email' => 'Insira um e-mail valido!',
            'usuario.required' => 'O campo usuário é obrigatório!',
            'senha.required' => 'O campo senha é obrigatório!'
        ];

        $request->validate($regras, $feedback);

        $credenciais = [
            'email' => $request->get('usuario'),
            'password' => $request->get('senha'),
        ];

        // Autenticacao pelo Guard Padrao do Laravel
        if (Auth::attempt($credenciais, $request->boolean('remember'))) {
            $request->session()->regenerate();

            return redirect()->intended(route('app.home'));
        }

        return redirect()->route('site.login', ['erro' => 1])
            ->withInput($request->only('usuario'));
    }

    public function sair(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('site.index');
    }
}
