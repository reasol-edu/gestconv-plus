<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\EducationalCentre;
use App\Entity\EmailDigestItem;
use App\Entity\EmailNotificationLog;
use App\Entity\Teacher;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * El envío de los avisos por correo, común a todos los notificadores (partes y sanciones, reservas, incidencias): respeta si
 * cada docente quiere recibir ese aviso («notifications.receive_<evento>»), lo guarda para el resumen diario si lo ha elegido
 * («notifications.email_delivery»), pone el prefijo de asunto del centro y deja constancia en el registro de avisos.
 *
 * Las líneas del resumen y el registro se guardan en el momento (flush): quien avisa ya ha guardado lo suyo antes de llamar, y
 * así un fallo posterior de esa misma petición no hace perder la constancia de un correo que sí salió.
 */
final class EmailDelivery
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly AppSettingsInterface $settings,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        #[Autowire(env: 'MAILER_FROM')]
        private readonly string $fromAddress,
        #[Autowire('%app.name%')]
        private readonly string $appName,
    ) {}

    /**
     * Un aviso a un docente: el asunto es «emails.<evento>.subject» y la plantilla recibe `params` y `transPrefix`. Si el docente
     * recibe los avisos en el resumen diario, se guarda una línea con el primer enlace del contexto en lugar de enviarlo.
     *
     * @param array<string, string|int> $params
     * @param array<string, mixed>      $context
     */
    public function dispatch(EducationalCentre $centre, Teacher $teacher, string $eventKey, array $params, string $template, array $context, ?DataPart $attachment = null): void
    {
        $email = $teacher->getEmail();
        if ($email === null || !$this->receives($centre, $teacher, $eventKey)) {
            return;
        }

        if ($this->usesDigest($centre, $teacher)) {
            $url = $context['reportUrl'] ?? $context['sanctionUrl'] ?? $context['studentUrl'] ?? $context['bookingsUrl'] ?? $context['issueUrl'] ?? null;
            $this->queueDigestItem($centre, $teacher, $eventKey, $params, is_string($url) ? $url : null);

            return;
        }

        $message = (new TemplatedEmail())
            ->to(new Address($email, $teacher->getName()->full()))
            ->subject($this->withSubjectPrefix($centre, $this->translator->trans("emails.$eventKey.subject", $params, 'emails')))
            ->htmlTemplate($template)
            ->context($context + [
                'teacher'     => $teacher,
                'params'      => $params,
                'transPrefix' => "emails.$eventKey",
            ]);

        if ($attachment !== null) {
            $message->addPart($attachment);
        }

        $this->send($centre, $teacher, $eventKey, $message);
    }

    /** Si el docente recibe los avisos del centro en un único resumen diario. */
    public function usesDigest(EducationalCentre $centre, Teacher $teacher): bool
    {
        return $this->settings->getForTeacherInCentre('notifications.email_delivery', $teacher, $centre) === 'daily_digest';
    }

    /**
     * Guarda una línea para el próximo resumen diario del docente ({@see EmailDigestSender}); su texto es la traducción
     * «emails.digest.line.<evento>» con estos parámetros.
     *
     * @param array<string, scalar|null> $params
     */
    public function queueDigestItem(EducationalCentre $centre, Teacher $teacher, string $eventKey, array $params, ?string $url): void
    {
        if ($teacher->getEmail() === null || !$this->receives($centre, $teacher, $eventKey)) {
            return;
        }

        $this->em->persist(new EmailDigestItem($centre, $teacher, $eventKey, $params, $url, $this->clock->now()));
        $this->em->flush();
    }

    /**
     * Envía un resumen diario con estas líneas (todas del mismo docente y centro), agrupadas por sección, y lo anota en el
     * registro. Devuelve false si el transporte falló.
     *
     * @param list<EmailDigestItem> $items
     */
    public function sendDigest(Teacher $teacher, EducationalCentre $centre, array $items): bool
    {
        $address = $teacher->getEmail();
        // Lo que quedara en cola de una cuenta que se ha desactivado después se descarta.
        if ($address === null || !$teacher->isActive() || $items === []) {
            return true;
        }

        /** @var array<string, array<string, array{text: string, url: ?string, times: int}>> $sections */
        $sections = [];
        foreach ($items as $item) {
            $section = EmailDigestSections::forEvent($item->getEventKey());
            $text    = $this->translator->trans('emails.digest.line.' . $item->getEventKey(), $item->getParams(), 'emails');
            $key     = $text . '|' . ($item->getUrl() ?? '');
            if (isset($sections[$section][$key])) {
                ++$sections[$section][$key]['times'];
            } else {
                $sections[$section][$key] = ['text' => $text, 'url' => $item->getUrl(), 'times' => 1];
            }
        }

        $ordered = [];
        foreach (EmailDigestSections::ORDER as $section) {
            if (isset($sections[$section])) {
                $ordered[] = [
                    'title' => $this->translator->trans('emails.digest.section.' . $section, [], 'emails'),
                    'lines' => array_values($sections[$section]),
                ];
            }
        }

        $count  = array_sum(array_map(static fn (array $s): int => count($s['lines']), $ordered));
        $params = ['%count%' => $count, '%centre%' => $centre->getName()];

        $message = (new TemplatedEmail())
            ->to(new Address($address, $teacher->getName()->full()))
            ->subject($this->withSubjectPrefix($centre, $this->translator->trans('emails.daily_digest.subject', $params, 'emails')))
            ->htmlTemplate('email/daily_digest.html.twig')
            ->context([
                'teacher'     => $teacher,
                'params'      => $params,
                'transPrefix' => 'emails.daily_digest',
                'sections'    => $ordered,
            ]);

        return $this->send($centre, $teacher, 'daily_digest', $message);
    }

    /**
     * Si este tipo de aviso llega al docente: ajuste «notifications.receive_<evento>» (global, de centro o del docente; un nivel
     * superior puede bloquearlo). Solo un «no» explícito lo detiene, de modo que un evento sin ajuste propio se sigue enviando.
     * A una cuenta desactivada no le llega ninguno: llevan datos del alumnado y esa persona ya no puede entrar a verlos.
     */
    private function receives(EducationalCentre $centre, Teacher $teacher, string $eventKey): bool
    {
        return $teacher->isActive() && $this->settings->getForTeacherInCentre('notifications.receive_' . $eventKey, $teacher, $centre) !== false;
    }

    private function withSubjectPrefix(EducationalCentre $centre, string $subject): string
    {
        $raw    = $this->settings->getForCentre('notifications.email_subject_prefix', $centre);
        $prefix = is_string($raw) ? trim($raw) : '';

        return $prefix === '' ? $subject : $prefix . ' ' . $subject;
    }

    private function send(EducationalCentre $centre, Teacher $recipient, string $eventKey, TemplatedEmail $email): bool
    {
        $email->from(new Address($this->fromAddress, $this->appName));

        $success      = true;
        $errorMessage = null;

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $success      = false;
            $errorMessage = $e->getMessage();
            $this->logger->error('No se pudo enviar el email "{subject}": {error}', [
                'subject' => $email->getSubject(),
                'error'   => $e->getMessage(),
            ]);
        }

        if ($this->settings->getForCentre('notifications.email_log_enabled', $centre)) {
            $this->em->persist(new EmailNotificationLog(
                $centre,
                $recipient,
                $recipient->getName()->full(),
                $eventKey,
                (string) $email->getSubject(),
                $success,
                $errorMessage,
                $this->clock->now(),
            ));
            $this->em->flush();
        }

        return $success;
    }
}
