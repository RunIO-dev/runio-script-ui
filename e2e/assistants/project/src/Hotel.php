<?php

declare(strict_types=1);

/**
 * The hotel: the application's own code, which the tools call.
 *
 * It keeps everything in one JSON file, so the project needs no database. The file is made
 * from the start data the first time it is needed.
 */
final class Hotel
{
    /** How many rooms the cleaning plan covers, and how many of them the worker plans in a second. */
    private const ROOMS = 12;
    private const ROOMS_A_SECOND = 2;

    public function __construct(
        private readonly string $file,
        private readonly string $startData,
    ) {
    }

    /**
     * All bookings, or those with one status.
     *
     * @param string|null $status 'booked', 'checked_in', 'cancelled' or 'no_show'. null for all
     *
     * @return list<array{id: int, guest: string, email: string, room: string, nights: int, total: float, status: string, arrival: string}>
     */
    public function bookings(?string $status = null): array
    {
        $bookings = $this->read()['bookings'];

        if ($status === null) {
            return $bookings;
        }

        return array_values(array_filter($bookings, static fn (array $booking): bool => $booking['status'] === $status));
    }

    /**
     * The bookings of one guest, by the guest's email, with the same keys as bookings().
     *
     * @return list<array{id: int, guest: string, email: string, room: string, nights: int, total: float, status: string, arrival: string}>
     */
    public function bookingsOf(string $email, ?string $status = null): array
    {
        return array_values(array_filter(
            $this->bookings($status),
            static fn (array $booking): bool => $booking['email'] === $email,
        ));
    }

    /** Cancels one booking: its status becomes 'cancelled'. */
    public function cancel(int $id): void
    {
        $this->change(static function (array &$data) use ($id): void {
            foreach ($data['bookings'] as &$booking) {
                if ($booking['id'] === $id) {
                    $booking['status'] = 'cancelled';

                    return;
                }
            }

            throw new InvalidArgumentException('There is no booking ' . $id . '.');
        });
    }

    /**
     * How many bookings came in on each of the last seven days.
     *
     * @return list<array{day: string, bookings: int}>
     */
    public function bookingsPerDay(): array
    {
        return $this->read()['bookings_per_day'];
    }

    /**
     * @return list<array{name: string, email: string, phone: string, country: string, notes: string}>
     */
    public function guests(): array
    {
        return $this->read()['guests'];
    }

    /**
     * One guest by email, or null when nobody has that email.
     *
     * @return array{name: string, email: string, phone: string, country: string, notes: string}|null
     */
    public function guest(string $email): ?array
    {
        foreach ($this->guests() as $guest) {
            if ($guest['email'] === $email) {
                return $guest;
            }
        }

        return null;
    }

    /**
     * Adds guests. Every row is an array with the keys 'name', 'email' and 'country'.
     *
     * @param iterable<array<string, mixed>> $rows
     *
     * @return int how many guests were added
     */
    public function importGuests(iterable $rows): int
    {
        $added = 0;

        $this->change(static function (array &$data) use ($rows, &$added): void {
            foreach ($rows as $row) {
                $data['guests'][] = [
                    'name' => (string) ($row['name'] ?? ''),
                    'email' => (string) ($row['email'] ?? ''),
                    'phone' => '',
                    'country' => (string) ($row['country'] ?? ''),
                    'notes' => '',
                ];
                ++$added;
            }
        });

        return $added;
    }

    /** Whether a voucher with this code is there already. */
    public function hasVoucher(string $code): bool
    {
        return in_array($code, array_column($this->read()['vouchers'], 'code'), true);
    }

    /** Adds a voucher for a number of free nights. */
    public function addVoucher(string $code, int $nights): void
    {
        $this->change(static function (array &$data) use ($code, $nights): void {
            $data['vouchers'][] = ['code' => $code, 'nights' => $nights];
        });
    }

    /**
     * @return list<array{code: string, nights: int}>
     */
    public function vouchers(): array
    {
        return $this->read()['vouchers'];
    }

    /**
     * Posts a notice for the staff.
     *
     * @param string       $urgency 'normal' or 'urgent'
     * @param list<string> $floors  the names of the floors it is for, such as 'Ground floor'
     */
    public function addNotice(string $urgency, array $floors, string $message): void
    {
        $this->change(static function (array &$data) use ($urgency, $floors, $message): void {
            $data['notices'][] = [
                'posted_at' => date('Y-m-d H:i'),
                'urgency' => $urgency,
                'floors' => array_values($floors),
                'message' => $message,
            ];
        });
    }

    /**
     * The notices, newest first. The floors of a notice are one text here: 'Ground floor, First floor'.
     *
     * @return list<array{posted_at: string, urgency: string, floors: string, message: string}>
     */
    public function notices(): array
    {
        return array_map(
            static fn (array $notice): array => ['floors' => implode(', ', $notice['floors'])] + $notice,
            array_reverse($this->read()['notices']),
        );
    }

    /**
     * Asks the worker to make the cleaning plan. It comes back at once: the worker plans the
     * rooms in the background, and cleaningPlan() says how far it is.
     */
    public function startCleaningPlan(): void
    {
        $this->change(static function (array &$data): void {
            $data['cleaning_plan'] = ['started' => microtime(true)];
        });
    }

    /**
     * How far the cleaning plan is: how many rooms are planned, and how many there are.
     * The plan is ready when both numbers are the same. null when no plan was ever asked for.
     *
     * @return array{done: int, total: int}|null
     */
    public function cleaningPlan(): ?array
    {
        $plan = $this->read()['cleaning_plan'];

        if ($plan === null) {
            return null;
        }

        // The worker of this small project is the clock: it plans two rooms a second.
        $done = (int) floor((microtime(true) - $plan['started']) * self::ROOMS_A_SECOND);

        return ['done' => min(self::ROOMS, max(0, $done)), 'total' => self::ROOMS];
    }

    /** @return array<string, mixed> */
    private function read(): array
    {
        if (!is_file($this->file)) {
            if (!is_dir(dirname($this->file))) {
                mkdir(dirname($this->file), 0o775, true);
            }
            copy($this->startData, $this->file);
        }

        return json_decode((string) file_get_contents($this->file), true, 16, JSON_THROW_ON_ERROR);
    }

    /** @param callable(array<string, mixed>): void $change */
    private function change(callable $change): void
    {
        $data = $this->read();
        $change($data);
        file_put_contents(
            $this->file,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) . "\n",
            LOCK_EX,
        );
    }
}
