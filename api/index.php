<?php

// Único Diretório Gravável do Lambda
if (! is_dir('/tmp/views')) {
    mkdir('/tmp/views', 0777, true);
}

// Garante que o env() Enxergue as Variáveis da Vercel
// O Laravel lê de $_ENV/$_SERVER, que dependem do variables_order do runtime.
foreach (getenv() as $chave => $valor) {
    $_ENV[$chave] = $_ENV[$chave] ?? $valor;
    $_SERVER[$chave] = $_SERVER[$chave] ?? $valor;
}

require __DIR__ . '/../public/index.php';
