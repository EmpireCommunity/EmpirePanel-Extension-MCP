<?php

return [
    'page' => [
        'title' => 'Não foi possível entrar',
        'invalid_client' => 'O aplicativo que enviou você até aqui não está registrado neste painel. Volte ao aplicativo e tente de novo.',
        'invalid_redirect' => 'O aplicativo enviou um endereço de retorno inválido. Por segurança, nada foi aprovado. Volte ao aplicativo e tente de novo.',
        'disabled' => 'O acesso de agentes de IA está desligado neste painel.',
    ],
    'mail' => [
        'subject' => ':panel: um agente de IA foi conectado à sua conta',
        'greeting' => 'Olá, :name!',
        'connected' => 'O agente de IA ":app" acabou de ser conectado à sua conta do :panel. Ele pode agir como você pelo MCP, dentro dos limites que você definiu em Conta -> Agente de IA.',
        'not_you' => 'Se não foi você, desconecte-o agora pela página abaixo e troque sua senha.',
        'action' => 'Gerenciar agentes conectados',
    ],
    'errors' => [
        'session_required' => 'Esta ação precisa ser feita com você conectado ao painel no navegador.',
        'request_expired' => 'Este pedido de acesso expirou ou já foi usado. Inicie a conexão de novo pelo seu agente de IA.',
        'limit_connections' => 'Você já tem o máximo de agentes conectados (:max). Desconecte um e tente de novo.',
        'limit_keys' => 'Sua conta atingiu o limite de chaves de API. Apague uma em Credenciais de API e tente de novo.',
        'connection_not_found' => 'Essa conexão não foi encontrada.',
    ],
];
