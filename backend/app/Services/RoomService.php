<?php

namespace App\Services;

use App\DTOs\CreateRoomDTO;
use App\DTOs\UpdateRoomDTO;
use App\Infrastructure\Cache\Contracts\ApplicationCacheInterface;
use App\Models\Room;
use App\Services\Contracts\RoomServiceInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Service Layer untuk Pengelolaan Ruang Rapat.
 * Mengenkapsulasi query database dan transaksi multi-tulis (caching didelegasikan ke Infrastructure adapter).
 */
class RoomService implements RoomServiceInterface
{
    public function __construct(
        protected ApplicationCacheInterface $cache
    ) {}

    /**
     * Mengambil daftar ruangan dengan pagination dan filter aktif.
     */
    public function getRooms(?string $role = null, int $perPage = 25): LengthAwarePaginator
    {
        $page = request()->integer('page', 1);
        $roleKey = $role === 'admin' ? 'admin' : 'public';
        $cacheKey = "rooms_list_{$roleKey}_p{$page}_l{$perPage}";

        $fetcher = function () use ($role, $perPage): LengthAwarePaginator {
            $query = Room::query();

            if ($role !== 'admin') {
                $query->where('is_active', true);
            }

            return $query->latest()->orderByDesc('id')->paginate($perPage);
        };

        return $this->cache->rememberFailOpen($cacheKey, 60, $fetcher, 'RoomService');
    }

    /**
     * Membuat data ruangan baru dalam transaksi DB.
     */
    public function createRoom(CreateRoomDTO|array $data): Room
    {
        $payload = $data instanceof CreateRoomDTO ? $data->toArray() : $data;

        $room = DB::transaction(function () use ($payload): Room {
            $created = Room::create($payload);

            activity('room')
                ->performedOn($created)
                ->log('Ruangan baru dibuat');

            return $created;
        });

        $this->cache->forgetBookingAvailability();
        $this->cache->forgetRoomLists();

        return $room;
    }

    /**
     * Mencari ruangan berdasarkan ID.
     */
    public function findRoom(int|string $id): ?Room
    {
        return Room::find($id);
    }

    /**
     * Memperbarui data ruangan dalam transaksi DB.
     */
    public function updateRoom(Room $room, UpdateRoomDTO|array $data): Room
    {
        $payload = $data instanceof UpdateRoomDTO ? $data->toArray() : $data;

        DB::transaction(function () use ($room, $payload): void {
            $room->update($payload);
        });

        $this->cache->forgetBookingAvailability();
        $this->cache->forgetRoomLists();

        return $room->refresh();
    }

    /**
     * Menonaktifkan dan menghapus ruangan dalam transaksi DB (multi-tulis).
     */
    public function deleteRoom(Room $room): void
    {
        DB::transaction(function () use ($room): void {
            $room->update(['is_active' => false]);
            $room->delete();

            activity('room')
                ->performedOn($room)
                ->log('Ruangan dinonaktifkan / dihapus');
        });

        $this->cache->forgetBookingAvailability();
        $this->cache->forgetRoomLists();
    }
}
