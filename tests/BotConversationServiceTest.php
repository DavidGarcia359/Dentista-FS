<?php

declare(strict_types=1);

namespace Dental\Tests;

use Dental\Core\Migrator;
use Dental\Repositories\AppointmentRepository;
use Dental\Repositories\BotConversationRepository;
use Dental\Repositories\ChairRepository;
use Dental\Repositories\PatientRepository;
use Dental\Repositories\ProcedureRepository;
use Dental\Repositories\ProviderBlockRepository;
use Dental\Repositories\ProviderRepository;
use Dental\Repositories\ReminderRepository;
use Dental\Repositories\SettingRepository;
use Dental\Services\BotConversationService;
use Dental\Services\ReminderService;
use Dental\Services\ScheduleService;
use Dental\Services\WhatsAppManualSender;
use PDO;
use PHPUnit\Framework\TestCase;

final class BotConversationServiceTest extends TestCase
{
    private const DB = 'dentista_fs_phpunit';

    private static ?PDO $pdo = null;
    private static BotConversationService $bot;
    private static BotConversationRepository $convRepo;
    private static AppointmentRepository $apptRepo;
    private static int $drErickId;
    private static int $draEjemploId;
    private static int $chair1Id;
    private static int $chair2Id;
    private static int $limpiezaId;
    private static int $registeredPatientId;

    public static function setUpBeforeClass(): void
    {
        try {
            $server = new PDO(
                'mysql:host=127.0.0.1;connect_timeout=3;charset=utf8mb4',
                'root',
                '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (\PDOException $e) {
            self::markTestSkipped('MySQL no disponible: ' . $e->getMessage());
        }

        $server->exec('DROP DATABASE IF EXISTS `' . self::DB . '`');
        $server->exec('CREATE DATABASE `' . self::DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        $pdo = new PDO(
            'mysql:host=127.0.0.1;dbname=' . self::DB . ';charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        (new Migrator($pdo, dirname(__DIR__) . '/database/migrations'))->migrate();

        self::$pdo = $pdo;

        $pdo->exec("INSERT INTO users (name, email, password, role, is_active, created_at, updated_at)
                    VALUES ('Admin Test', 'admin@test.local', 'hash', 'admin', 1, NOW(), NOW())");

        $pdo->exec("INSERT INTO providers (name, type, specialty, is_active, created_at, updated_at) VALUES
                    ('Dr. Erick', 'internal', 'Odontología General', 1, NOW(), NOW()),
                    ('Dra. Ejemplo', 'internal', 'Odontología General', 1, NOW(), NOW())");
        self::$drErickId = 1;
        self::$draEjemploId = 2;

        $pdo->exec("INSERT INTO chairs (name, is_active, sort, created_at, updated_at) VALUES
                    ('Sillón 1', 1, 1, NOW(), NOW()),
                    ('Sillón 2', 1, 2, NOW(), NOW())");
        self::$chair1Id = 1;
        self::$chair2Id = 2;

        $pdo->exec("INSERT INTO procedures (name, category, default_duration_minutes, base_price, requires_deposit, deposit_amount, is_active, created_at, updated_at) VALUES
                    ('Consulta', 'Diagnóstico', 30, 300.00, 0, NULL, 1, NOW(), NOW()),
                    ('Limpieza', 'Prevención', 45, 500.00, 0, NULL, 1, NOW(), NOW()),
                    ('Extracción', 'Cirugía', 30, 600.00, 0, NULL, 1, NOW(), NOW()),
                    ('Placa dental', 'Prótesis', 60, 2500.00, 1, 1250.00, 1, NOW(), NOW())");
        self::$limpiezaId = 2;

        $pdo->exec("INSERT INTO patients (first_name, last_name, phone, birth_date, created_at, updated_at)
                    VALUES ('David', 'Compañero', '6421570898', '2003-04-10', NOW(), NOW())");
        self::$registeredPatientId = (int) $pdo->lastInsertId();

        $settings = new SettingRepository($pdo);
        $blocks = new ProviderBlockRepository($pdo);
        self::$convRepo = new BotConversationRepository($pdo);
        self::$apptRepo = new AppointmentRepository($pdo);

        self::$bot = new BotConversationService(
            self::$convRepo,
            new PatientRepository($pdo),
            new ProviderRepository($pdo),
            new ChairRepository($pdo),
            new ProcedureRepository($pdo),
            self::$apptRepo,
            $blocks,
            new ScheduleService($settings, $blocks),
            new ReminderService(new ReminderRepository($pdo), $settings, new WhatsAppManualSender()),
        );
    }

    public function testSaludoReconoceClienteRegistradoYClienteNuevo(): void
    {
        // Cliente registrado (6421570898 -> David)
        $resReg = self::$bot->handleIncoming('5216421570898@c.us', 'Buenos días', '', false);
        $this->assertTrue($resReg['ok']);
        $this->assertSame('greeting', $resReg['intent']);
        $this->assertTrue($resReg['patient_registered']);
        $this->assertStringContainsString('¡Buenos días, *David*!', $resReg['reply']);
        $this->assertStringContainsString('4️⃣ *Hablar con el dentista*', $resReg['reply']);

        // Cliente nuevo (no registrado)
        $resNew = self::$bot->handleIncoming('5216429990000@c.us', 'Buenos días', '', false);
        $this->assertTrue($resNew['ok']);
        $this->assertFalse($resNew['patient_registered']);
        $this->assertStringContainsString('¡Buenos días! 🦷 Bienvenido(a) a *Dental FS*.', $resNew['reply']);
    }

    public function testIgnoraMensajesDeGruposYEstados(): void
    {
        $resGroup = self::$bot->handleIncoming('120363409069368165@g.us', 'Buenos días a todos', '', false);
        $this->assertTrue($resGroup['ignored']);
        $this->assertSame('group_or_broadcast', $resGroup['reason']);
    }

    public function testFlujoHorariosPreguntaDiaYMuestraDentistasDisponibles(): void
    {
        $phone = '5216421570898@c.us';

        // Pide ver horarios sin decir qué día
        $step1 = self::$bot->handleIncoming($phone, 'Quiero ver horarios', '', false);
        $this->assertSame('ask_schedule_no_day', $step1['intent']);
        $this->assertSame('awaiting_schedule_date', $step1['state']);
        $this->assertStringContainsString('¿Para qué día te gustaría consultar los horarios disponibles?', $step1['reply']);

        // Responde un día hábil futuro (próximo miércoles)
        $step2 = self::$bot->handleIncoming($phone, 'Para el miércoles', '', false);
        $this->assertSame('ask_schedule_for_day', $step2['intent']);
        $this->assertSame('schedule_shown', $step2['state']);
        $this->assertStringContainsString('*Dr. Erick*', $step2['reply']);
        $this->assertStringContainsString('*Dra. Ejemplo*', $step2['reply']);
    }

    public function testFlujoClienteExploratorioPreguntaServiciosYPrecios(): void
    {
        $phone = '5216428881111@c.us';

        // 1. Pregunta general por precios
        $s1 = self::$bot->handleIncoming($phone, 'Quisiera preguntar sobre el precio de sus servicios', '', false);
        $this->assertSame('ask_services_general', $s1['intent']);
        $this->assertStringContainsString('¿Sobre qué servicio te gustaría saber?', $s1['reply']);

        // 2. Pregunta cuáles servicios ofrece
        $s2 = self::$bot->handleIncoming($phone, '¿Cuáles servicios ofrece?', '', false);
        $this->assertSame('ask_service_list', $s2['intent']);
        $this->assertStringContainsString('Limpieza', $s2['reply']);
        $this->assertStringContainsString('Extracción', $s2['reply']);

        // 3. Pregunta precio de limpieza
        $s3 = self::$bot->handleIncoming($phone, '¿Y qué precio tiene la limpieza?', '', false);
        $this->assertSame('ask_service_price', $s3['intent']);
        $this->assertStringContainsString('$500.00 MXN', $s3['reply']);
        $this->assertStringContainsString('45 minutos', $s3['reply']);

        // 4. Se despide dando las gracias
        $s4 = self::$bot->handleIncoming($phone, 'Ahh okey, gracias.', '', false);
        $this->assertSame('courtesy_closing', $s4['intent']);
        $this->assertSame('idle', $s4['state']);
    }

    public function testFlujoClienteDecididoNoRegistradoPideDatosYAnticipo(): void
    {
        $phone = '5216427772222@c.us';

        // 1. Pregunta precio y tiempo de limpieza
        $s1 = self::$bot->handleIncoming($phone, 'Me gustaría saber el precio de limpieza y en cuánto tiempo aprox lo realiza', '', false);
        $this->assertSame('ask_service_price', $s1['intent']);
        $this->assertStringContainsString('$500.00 MXN', $s1['reply']);
        $this->assertStringContainsString('45 minutos', $s1['reply']);

        // 2. Pregunta horarios para el próximo jueves
        $s2 = self::$bot->handleIncoming($phone, 'Perfecto, ¿y qué horarios tienes disponibles para el jueves?', '', false);
        $this->assertSame('ask_schedule_for_day', $s2['intent']);
        $targetDate = $s2['target_date'];

        // 3. Pide apartar a las 4 pm con el Dr. Erick -> Como NO está registrado, pide nombre completo y fecha de nacimiento
        $s3 = self::$bot->handleIncoming($phone, 'Perfecto me aparta para las 4 pm con el Dr. Erick', '', false);
        $this->assertSame('ask_new_patient_info', $s3['intent']);
        $this->assertSame('awaiting_new_patient_info', $s3['state']);
        $this->assertStringContainsString('nombre completo', $s3['reply']);
        $this->assertStringContainsString('fecha de nacimiento', $s3['reply']);

        // 4. Envía nombre completo y fecha de nacimiento -> Pide anticipo de $250.00 y avisa que lo pondrán en contacto con el dentista
        $s4 = self::$bot->handleIncoming($phone, 'Carlos Mendoza Ruiz, 15/05/1999', '', false);
        $this->assertSame('new_patient_info_completed', $s4['intent']);
        $this->assertSame('awaiting_deposit_assistant', $s4['state']);
        $this->assertSame('Carlos Mendoza Ruiz', $s4['captured_name']);
        $this->assertSame('1999-05-15', $s4['captured_birth_date']);
        $this->assertStringContainsString('$250.00 MXN', $s4['reply']);
        $this->assertStringContainsString('Dr. Erick', $s4['reply']);
        $this->assertStringContainsString('en contacto con el dentista', $s4['reply']);

        // Verificar que aparece en la bandeja de Solicitudes por WhatsApp del asistente
        $pending = self::$convRepo->pendingAssistantRequests();
        $this->assertNotEmpty($pending);
        $this->assertSame('Carlos Mendoza Ruiz', $pending[0]['captured_name']);
        $this->assertSame($targetDate, $pending[0]['target_date']);
        $this->assertSame('16:00', $pending[0]['target_time']);
    }

    public function testNotificaSiElHorarioSeOcupoDespuesDeMediaHora(): void
    {
        $phone = '5216421570898@c.us'; // David (registrado)

        // 1. Consulta horarios para el próximo viernes
        $s1 = self::$bot->handleIncoming($phone, '¿Qué horarios tienes para el viernes?', '', false);
        $fridayDate = $s1['target_date'];

        // 2. Mientras el cliente tarda media hora en contestar, alguien más ocupa las 11:00 AM con el Dr. Erick
        self::$apptRepo->create(
            self::$registeredPatientId,
            self::$drErickId,
            self::$chair1Id,
            $fridayDate . ' 11:00:00',
            $fridayDate . ' 11:30:00',
            30,
            'Cita agendada en recepción',
            [1],
            1,
        );

        // 3. El cliente intenta apartar a las 11:00 AM con el Dr. Erick
        $s2 = self::$bot->handleIncoming($phone, 'Me aparta para las 11:00 am con el Dr. Erick', '', false);
        $this->assertSame('slot_already_occupied', $s2['intent']);
        $this->assertStringContainsString('ya fue ocupado', $s2['reply']);
        $this->assertStringContainsString('aún tenemos disponibles', $s2['reply']);
    }
}
