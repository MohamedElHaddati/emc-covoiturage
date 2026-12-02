<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\City;
use App\Service\BookingService;
use App\Service\ReviewService;
use App\Service\TripReadModel;
use App\Service\TripService;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class CarpoolController extends AbstractController
{
    public function __construct(
        private Connection $db,
        private EntityManagerInterface $entities,
        private BookingService $bookings,
        private TripService $trips,
        private TripReadModel $readModel,
        private ReviewService $reviews,
        private CsrfTokenManagerInterface $csrf,
    ) {
    }

    #[Route('/', name: 'home', methods: ['GET'])]
    public function search(Request $request): Response
    {
        $morocco = new DateTimeZone('Africa/Casablanca');
        $day = $request->query->getString('date', (new DateTimeImmutable('tomorrow', $morocco))->format('Y-m-d'));
        $from = $request->query->getInt('from');
        $to = $request->query->getInt('to');
        $results = [];
        $searched = $from > 0 && $to > 0 && $from !== $to;
        if ($searched) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, $morocco);
            if (!$date || $date->format('Y-m-d') !== $day) {
                throw $this->createNotFoundException('Date de recherche invalide.');
            }

            $utc = new DateTimeZone('UTC');
            $results = $this->readModel->search(
                $from,
                $to,
                $date->setTimezone($utc)->format('Y-m-d H:i:s'),
                $date->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
            );
        }

        $demo = !$from && !$to ? $this->readModel->nextDemoSegment() : false;
        if ($demo) {
            $demo['date'] = (new DateTimeImmutable($demo['scheduled_at'], new DateTimeZone('UTC')))
                ->setTimezone($morocco)->format('Y-m-d');
        }

        return $this->render('search.html.twig', compact('from', 'to', 'day', 'results', 'searched', 'demo') + ['cities' => $this->cities()]);
    }

    #[Route('/connexion', name: 'login', methods: ['GET', 'POST'])]
    public function login(Request $request): Response
    {
        $error = null;
        if ($request->isMethod('POST')) {
            $this->checkToken($request, 'login');
            $member = $this->db->fetchAssociative('SELECT id, display_name, password_hash FROM app_user WHERE email = ?', [
                trim($request->request->getString('email')),
            ]);
            if ($member && password_verify($request->request->getString('password'), $member['password_hash'])) {
                $session = $request->getSession();
                $session->migrate(true);
                $session->set('member_id', (int) $member['id']);
                $session->set('member_name', $member['display_name']);

                $trip = $request->query->getInt('trip');
                $board = $request->query->getInt('board');
                $exit = $request->query->getInt('exit');
                if ($trip > 0 && $board > 0 && $exit > 0) {
                    return $this->redirectToRoute('trip', ['id' => $trip, 'board' => $board, 'exit' => $exit], 303);
                }

                return $this->redirectToRoute('home', status: 303);
            }
            $error = 'Identifiants invalides.';
        }

        return $this->render('login.html.twig', ['error' => $error]);
    }

    #[Route('/deconnexion', name: 'logout', methods: ['POST'])]
    public function logout(Request $request): Response
    {
        $this->checkToken($request, 'logout');
        $request->getSession()->invalidate();

        return $this->redirectToRoute('home', status: 303);
    }

    #[Route('/trajets/{id<\d+>}', name: 'trip', methods: ['GET'])]
    public function trip(int $id, Request $request): Response
    {
        $trip = $this->readModel->trip($id);
        if (!$trip) {
            throw $this->createNotFoundException('Trajet introuvable.');
        }

        $stops = $this->readModel->stops($id);
        $board = $request->query->getInt('board', (int) $stops[0]['id']);
        $exit = $request->query->getInt('exit', (int) $stops[count($stops) - 1]['id']);
        try {
            $portion = $this->bookings->portion($trip, $board, $exit);
        } catch (DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
            $portion = null;
        }
        $now = BookingService::utcNow();

        return $this->render('trip.html.twig', compact('trip', 'stops', 'board', 'exit', 'portion', 'now'));
    }

    #[Route('/trajets/{id<\d+>}/reserver', name: 'reserve', methods: ['POST'])]
    public function reserve(int $id, Request $request): Response
    {
        $member = $this->member($request);
        if (!$member) {
            return $this->redirectToRoute('login', status: 303);
        }
        $this->checkToken($request, 'reserve-'.$id);
        $board = $request->request->getInt('board');
        $exit = $request->request->getInt('exit');

        try {
            $booking = $this->bookings->reserve($id, $member, $board, $exit, $request->request->getInt('quantity'));
            $this->addFlash('success', "Réservation n°$booking confirmée. Le paiement a été simulé.");

            return $this->redirectToRoute('bookings', status: 303);
        } catch (DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('trip', ['id' => $id, 'board' => $board, 'exit' => $exit], 303);
        }
    }

    #[Route('/mes-reservations', name: 'bookings', methods: ['GET'])]
    public function bookings(Request $request): Response
    {
        $member = $this->member($request);
        if (!$member) {
            return $this->redirectToRoute('login');
        }

        return $this->render('bookings.html.twig', ['bookings' => $this->readModel->passengerBookings($member), 'now' => BookingService::utcNow()]);
    }

    #[Route('/trajets/{id<\d+>}/reservations/{booking<\d+>}/annuler', name: 'cancel_booking', methods: ['POST'])]
    public function cancelBooking(int $id, int $booking, Request $request): Response
    {
        return $this->perform($request, 'cancel-booking-'.$booking, 'bookings', fn (int $member) => $this->bookings->cancelBooking($id, $booking, $member), 'Réservation annulée. Remboursement simulé.');
    }

    #[Route('/conducteur', name: 'driver', methods: ['GET'])]
    public function driver(Request $request): Response
    {
        $member = $this->member($request);
        if (!$member) {
            return $this->redirectToRoute('login');
        }

        return $this->render('driver.html.twig', [
            'trips' => $this->readModel->driverTrips($member),
            'bookings' => $this->readModel->driverBookings($member),
            'vehicles' => $this->db->fetchAllAssociative('SELECT * FROM vehicle WHERE owner_id = ? ORDER BY id', [$member]),
            'cities' => $this->cities(),
            'now' => BookingService::utcNow(),
        ]);
    }

    #[Route('/conducteur/vehicules', name: 'vehicle_create', methods: ['POST'])]
    public function createVehicle(Request $request): Response
    {
        return $this->perform($request, 'vehicle', 'driver', function (int $member) use ($request): void {
            $description = trim($request->request->getString('description'));
            $seats = $request->request->getInt('seats');
            if ($description === '' || mb_strlen($description) > 150 || $seats < 1 || $seats > 20) {
                throw new DomainException('Indiquez une description et une capacité entre 1 et 20 places.');
            }
            $this->db->insert('vehicle', ['owner_id' => $member, 'description' => $description, 'passenger_seats' => $seats]);
        }, 'Véhicule ajouté.');
    }

    #[Route('/conducteur/trajets', name: 'trip_create', methods: ['POST'])]
    public function createTrip(Request $request): Response
    {
        return $this->perform($request, 'trip-create', 'driver', function (int $member) use ($request): void {
            $stops = [];
            foreach ($request->request->all('stops') as $stop) {
                if (!is_array($stop)) {
                    throw new DomainException('Arrêt invalide.');
                }
                $city = filter_var($stop['city'] ?? null, FILTER_VALIDATE_INT);
                $time = $stop['time'] ?? '';
                $fare = filter_var($stop['fare'] ?? '', FILTER_VALIDATE_INT);
                if (!$city || !is_string($time) || $fare === false) {
                    throw new DomainException('Complétez les arrêts et saisissez les prix en centimes.');
                }
                $stops[] = ['city' => $city, 'time' => $time, 'fare' => $fare];
            }
            $this->trips->publish($member, $request->request->getInt('vehicle'), $request->request->getInt('seats'), $stops);
        }, 'Trajet publié.');
    }

    #[Route('/conducteur/trajets/{id<\d+>}/annuler', name: 'cancel_trip', methods: ['POST'])]
    public function cancelTrip(int $id, Request $request): Response
    {
        return $this->perform($request, 'cancel-trip-'.$id, 'driver', fn (int $member) => $this->bookings->cancelTrip($id, $member), 'Trajet annulé. Les remboursements ont été simulés.');
    }

    #[Route('/membres/{id<\d+>}', name: 'profile', methods: ['GET'])]
    public function profile(int $id): Response
    {
        $member = $this->db->fetchAssociative('SELECT id, display_name FROM app_user WHERE id = ?', [$id]);
        if (!$member) {
            throw $this->createNotFoundException('Profil introuvable.');
        }

        $reviews = $this->db->fetchAllAssociative('SELECT r.score, r.comment, m.display_name FROM review r JOIN app_user m ON m.id = r.author_id WHERE r.recipient_id = ? ORDER BY r.id DESC', [$id]);
        $rating = $this->db->fetchOne('SELECT AVG(score) FROM review WHERE recipient_id = ?', [$id]);

        return $this->render('profile.html.twig', compact('member', 'reviews', 'rating'));
    }

    #[Route('/trajets/{id<\d+>}/reservations/{booking<\d+>}/avis', name: 'review_create', methods: ['POST'])]
    public function review(int $id, int $booking, Request $request): Response
    {
        $space = $request->request->getString('space') === 'driver' ? 'driver' : 'bookings';

        return $this->perform($request, 'review-'.$booking, $space, fn (int $member) => $this->reviews->publish($id, $booking, $member, $request->request->getInt('score'), $request->request->getString('comment')), 'Avis publié.');
    }

    private function cities(): array
    {
        return $this->entities->getRepository(City::class)->findBy([], ['name' => 'ASC']);
    }

    private function member(Request $request): int
    {
        return (int) $request->getSession()->get('member_id');
    }

    private function checkToken(Request $request, string $id): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken($id, $request->request->getString('_token')))) {
            throw new AccessDeniedHttpException('Le formulaire a expiré.');
        }
    }

    private function perform(Request $request, string $token, string $destination, callable $action, string $success): Response
    {
        $member = $this->member($request);
        if (!$member) {
            return $this->redirectToRoute('login', status: 303);
        }
        $this->checkToken($request, $token);
        try {
            $action($member);
            $this->addFlash('success', $success);
        } catch (DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute($destination, status: 303);
    }
}
