<?php

namespace App\Repository;

use App\Entity\SMTPTLS_Reports;
use App\Entity\SMTPTLS_Policies;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @extends ServiceEntityRepository<SMTPTLS_Reports>
 *
 * @method SMTPTLS_Reports|null find($id, $lockMode = null, $lockVersion = null)
 * @method SMTPTLS_Reports|null findOneBy(array $criteria, array $orderBy = null)
 * @method SMTPTLS_Reports[]    findAll()
 * @method SMTPTLS_Reports[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class SMTPTLS_ReportsRepository extends ServiceEntityRepository
{
    private $security;
    public function __construct(ManagerRegistry $registry, Security $security)
    {
        parent::__construct($registry, SMTPTLS_Reports::class);
        $this->security = $security;
    }

    //    /**
    //     * @return SMTPTLS_Reports[] Returns an array of SMTPTLS_Reports objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('m')
    //            ->andWhere('m.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('m.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?SMTPTLS_Reports
    //    {
    //        return $this->createQueryBuilder('m')
    //            ->andWhere('m.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }

    public function getDomain($report)
    {
        // Access checks must use the domain the report belongs to (the same
        // field the listing is filtered by), not the domains referenced by
        // the individual policies, otherwise users could read reports that
        // merely mention one of their domains.
        $domain = $report->getDomain();
        if(is_null($domain)) {
            return array();
        }
        return array($domain->getId());
    }

    public function getTotalRows(array $domains): int
    {
        $qb = $this->createQueryBuilder('r')
        ->select('count(r.id)');

        $user = $this->security->getUser();
        if($user && in_array("ROLE_ADMIN", $user->getRoles())) {
            // Admins see all reports
            return $qb->getQuery()
                ->getOneOrNullResult()[1]
            ;
        }

        if(empty($domains)) {
            // Users without any domain must not see the total report count
            return 0;
        }

        $qb->andWhere('r.domain IN (:domains)')
        ->setParameter('domains', $domains);

        return $qb->getQuery()
            ->getOneOrNullResult()[1]
        ;
    }
}
