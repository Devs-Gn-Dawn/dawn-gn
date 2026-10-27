<?php

namespace App\Repository;

use App\Entity\CharacterType;
use App\Entity\EventType;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    //    /**
    //     * @return User[] Returns an array of User objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('u')
    //            ->andWhere('u.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('u.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?User
    //    {
    //        return $this->createQueryBuilder('u')
    //            ->andWhere('u.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }

    /**
     * @return User[]
     */
    public function findAdmins(): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.roles LIKE :role')
            ->setParameter('role', '%ROLE_ADMIN%')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<string> $eventValues EventType values (e.g. "dawn39")
     *
     * @return array<string, int> Keyed by faction label (e.g. "Nomads")
     */
    public function countUsersWithRegistrationForEventsByFaction(array $eventValues): array
    {
        if ($eventValues === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('u')
            ->select('COALESCE(u.faction, mainCharacter.faction) AS faction')
            ->addSelect('COUNT(DISTINCT u.id) AS cnt')
            ->innerJoin('u.registrations', 'r')
            ->leftJoin('u.characters', 'mainCharacter', 'WITH', 'mainCharacter.type = :mainType')
            ->andWhere('r.event IN (:events)')
            ->andWhere('COALESCE(u.faction, mainCharacter.faction) IS NOT NULL')
            ->groupBy('faction')
            ->setParameter('events', $eventValues)
            ->setParameter('mainType', CharacterType::MAIN)
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['faction']] = (int) $row['cnt'];
        }

        return $counts;
    }
}
