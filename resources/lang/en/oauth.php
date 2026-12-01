<?php

return [
    'page' => [
        'title' => 'Cannot sign in',
        'invalid_client' => 'The application that sent you here is not registered with this panel. Go back to the application and try again.',
        'invalid_redirect' => 'The application sent an invalid return address. For your safety nothing was approved. Go back to the application and try again.',
        'disabled' => 'AI agent access is turned off on this panel.',
    ],
    'mail' => [
        'subject' => ':panel: an AI agent was connected to your account',
        'greeting' => 'Hello :name!',
        'connected' => 'The AI agent ":app" was just connected to your :panel account. It can act as you through MCP, within the limits you set under Account -> AI Agent.',
        'not_you' => 'If this was not you, disconnect it now from the page below, and change your password.',
        'action' => 'Manage connected agents',
    ],
    'errors' => [
        'session_required' => 'This action must be done while signed in to the panel in your browser.',
        'request_expired' => 'This sign-in request has expired or was already used. Start the connection again from your AI agent.',
        'limit_connections' => 'You already have the maximum number of connected agents (:max). Disconnect one and try again.',
        'limit_keys' => 'Your account has reached the limit of API keys. Delete one under API Credentials and try again.',
        'connection_not_found' => 'That connection was not found.',
    ],
];
