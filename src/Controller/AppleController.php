<?php

namespace App\Controller;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

class AppleController extends AbstractController
{
    #[Route('/connect/apple', name: 'connect_apple')]
    public function connectApple(ClientRegistry $clientRegistry): RedirectResponse
    {
        return $clientRegistry->getClient('apple')->redirect(['name', 'email']);
    }

    #[Route('/connect/apple/check', name: 'connect_apple_check')]
    public function connectAppleCheck(Request $request): void
    {
        // handled by AppleAuthenticator
    }
}