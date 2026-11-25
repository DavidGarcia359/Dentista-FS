<?php

declare(strict_types=1);

namespace Tests\Core;

use Dental\Core\Response;
use PHPUnit\Framework\TestCase;

final class ResponseTest extends TestCase
{
    public function testDefaultConstructorAndGetters(): void
    {
        $response = new Response();

        $this->assertSame('', $response->body());
        $this->assertSame(200, $response->status());
        $this->assertSame([], $response->headers());
    }

    public function testHtmlTextJsonAndRedirectFactories(): void
    {
        $html = Response::html('<h1>Hola</h1>', 201);
        $this->assertSame('<h1>Hola</h1>', $html->body());
        $this->assertSame(201, $html->status());
        $this->assertSame('text/html; charset=utf-8', $html->headers()['Content-Type']);

        $text = Response::text('Texto plano', 400);
        $this->assertSame('Texto plano', $text->body());
        $this->assertSame(400, $text->status());
        $this->assertSame('text/plain; charset=utf-8', $text->headers()['Content-Type']);

        $json = Response::json(['mensaje' => 'Ortodoncia lista', 'ok' => true], 202);
        $this->assertSame('{"mensaje":"Ortodoncia lista","ok":true}', $json->body());
        $this->assertSame(202, $json->status());
        $this->assertSame('application/json; charset=utf-8', $json->headers()['Content-Type']);

        $redirect = Response::redirect('/agenda');
        $this->assertSame('', $redirect->body());
        $this->assertSame(302, $redirect->status());
        $this->assertSame('/agenda', $redirect->headers()['Location']);
    }

    public function testFileReturnsAttachmentWhenFileExistsAndSanitizesName(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'resp_test_');
        $this->assertNotFalse($tmpFile);
        file_put_contents($tmpFile, 'contenido-adjunto');

        try {
            $response = Response::file($tmpFile, 'application/pdf', "radiografia\"mal\r\n.pdf", false);

            $this->assertSame(200, $response->status());
            $this->assertSame('contenido-adjunto', $response->body());
            $headers = $response->headers();
            $this->assertSame('application/pdf', $headers['Content-Type']);
            $this->assertSame((string) strlen('contenido-adjunto'), $headers['Content-Length']);
            $this->assertSame('attachment; filename="radiografiamal.pdf"', $headers['Content-Disposition']);
            $this->assertSame('nosniff', $headers['X-Content-Type-Options']);

            $inlineResponse = Response::file($tmpFile, 'image/png', 'foto.png', true);
            $this->assertSame('inline; filename="foto.png"', $inlineResponse->headers()['Content-Disposition']);
        } finally {
            if (is_file($tmpFile)) {
                unlink($tmpFile);
            }
        }
    }

    public function testFileReturns404WhenFileDoesNotExist(): void
    {
        $missingPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'archivo_inexistente_' . uniqid('', true) . '.txt';
        $response = Response::file($missingPath, 'text/plain', 'faltante.txt');

        $this->assertSame(404, $response->status());
        $this->assertSame('', $response->body());
    }

    public function testSecurityHeadersContainExpectedDirectives(): void
    {
        $headers = Response::securityHeaders();

        $this->assertSame('SAMEORIGIN', $headers['X-Frame-Options']);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options']);
        $this->assertSame('same-origin', $headers['Referrer-Policy']);
        $this->assertArrayHasKey('Content-Security-Policy', $headers);
        $this->assertStringContainsString("default-src 'self'", $headers['Content-Security-Policy']);
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function testSendOutputsBody(): void
    {
        $response = Response::text('Respuesta enviada', 200);

        ob_start();
        $response->send();
        $output = ob_get_clean();

        $this->assertSame('Respuesta enviada', $output);
    }
}