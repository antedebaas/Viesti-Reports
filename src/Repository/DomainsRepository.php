<?php

namespace App\Repository;

use App\Entity\Domains;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

use Ante\DnsParser\TXTRecords;
use App\Enums\TXTRecordStates;

/**
 * @extends ServiceEntityRepository<Domains>
 *
 * @method Domains|null find($id, $lockMode = null, $lockVersion = null)
 * @method Domains|null findOneBy(array $criteria, array $orderBy = null)
 * @method Domains[]    findAll()
 * @method Domains[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class DomainsRepository extends ServiceEntityRepository
{
    private UsersRepository $usersRepository;

    public function __construct(ManagerRegistry $registry, UsersRepository $usersRepository)
    {
        parent::__construct($registry, Domains::class);
        $this->usersRepository = $usersRepository;
    }

    //    /**
    //     * @return Domains[] Returns an array of Domains objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('d')
    //            ->andWhere('d.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('d.id', 'ASC')
    //            ->setMaxDMARC_Results(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Domains
    //    {
    //        return $this->createQueryBuilder('d')
    //            ->andWhere('d.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }

    public function get_bimi_vmc_details(array $domains): array
    {
      $bimivmcinfo = array();
      foreach($domains as $key => $domain) {
          if(!is_null($domain->getBimivmcfile())){
              $bimivmcinfo[$domain->getId()] = openssl_x509_parse($domain->getBimivmcfile());
          }
      }
      return $bimivmcinfo;
    }

    public function findvalidtxtrecords(array $records): array {
      $result = array(
          'SPF'=> array(new TXTRecords\SPF1(""),TXTRecordStates::Fail),
          'DKIM'=> array(new TXTRecords\DKIM1(""),TXTRecordStates::Fail),
          'BIMI'=> array(new TXTRecords\BIMI1(""),TXTRecordStates::Fail),
          'STS'=> array(new TXTRecords\STSV1(""),TXTRecordStates::Fail),
          'DMARC'=> array(new TXTRecords\DMARC1(""),TXTRecordStates::Fail),
          'TLSRPT'=> array(new TXTRecords\TLSRPTV1(""),TXTRecordStates::Fail),
      );

      foreach($records as $record) {
          if($record->v()->version() == 1) {
              $result[$record->v()->type()] = array($record->v(),TXTRecordStates::Good);
          }
      }
      
      return $result;
  }

    public function validate_bimiv1_svg_file($svgContent) {
        $result = ['result' => true, 'errors' => []];
      
        // Check for '<?xml version' tag
        if (!preg_match('/^\<\?xml version="([^\"]+)"/', $svgContent)) {
          $result['result'] = false;
          $result['errors'][] = 'Invalid SVG: Missing <?xml version> tag';
        }
      
        // Check for root element '<svg>'
        if (!preg_match('/\<svg/', $svgContent)) {
          $result['result'] = false;
          $result['errors'][] = 'Invalid SVG: Missing <svg> root element';
        }
      
        // Check for mandatory attributes on '<svg>' element (baseProfile, version, no x,y)
        if (!preg_match('/<svg\s+[^>]*?(baseProfile|version|x|y)\s*=\s*["\']([^>]*?)["\']/i', $svgContent, $matches)) {
          if (!isset($matches[1]) || (isset($matches[1]) && ($matches[1] == 'baseProfile' || $matches[1] == 'version' || $matches[1] == 'x' || $matches[1] == 'y'))) {
            $result['result'] = false;
            $result['errors'][] = 'Invalid SVG: Missing mandatory attributes (baseProfile="tiny-ps", version="1.2") or unexpected attributes (x, y) on <svg> element';
          }
        } else {
          // Check baseProfile and version values
          if (isset($matches[1]) && isset($matches[3])) {
            if ($matches[1] == 'baseProfile' && strtolower($matches[3]) != 'tiny-ps') {
              $result['result'] = false;
              $result['errors'][] = 'Invalid SVG: baseProfile attribute on <svg> element should be set to "tiny-ps".';
            } else if ($matches[1] == 'version' && $matches[3] != '1.2') {
              $result['result'] = false;
              $result['errors'][] = 'Invalid SVG: version attribute on <svg> element should be set to "1.2".';
            }
          }
        }
      
        // Check for required elements (<title>) and optional (<desc>)
        if (!preg_match('/<title[^>]*>(.*?)<\/title>/is', $svgContent, $titleMatches)) {
          $result['result'] = false;
          $result['errors'][] = 'Invalid SVG: Missing required <title> element.';
        } else {
          // Check for content in <title> (assuming it reflects company name)
          if (empty(trim($titleMatches[1]))) {
            $result['result'] = false;
            $result['errors'][] = 'Invalid SVG: <title> element should contain company name.';
          }
        }
      
        // Presence of <desc> is not mandatory but recommended
        if (!preg_match('/<desc[^>]*>(.*?)<\/desc>/is', $svgContent)) {
          $result['result'] = false;
          $result['errors'][] = 'Invalid SVG: <desc> element is not present for accessibility.';
        }
      
        // Check for square aspect ratio (basic check)
        if (preg_match('/<svg\s+[^>]*?(width|height)\s*=\s*(["\'])(\d+)(["\'])/i', $svgContent, $matches)) {
          if (isset($matches[3]) && isset($matches[5]) && $matches[3] != $matches[5]) {
            $result['result'] = false;
            $result['errors'][] = 'Invalid SVG: Image is not a square aspect ratio (width and height should be equal).';
          }
        }
      
        // File size check (basic - can be improved for accuracy)
        if (strlen($svgContent) > 32 * 1024) {
          $result['result'] = false; // Can be a separate key for warnings
          $result['errors'][] = 'Invalid SVG: SVG file size exceeds recommended limit of 32 KB.';
        }

        // Check for external links or references (quoted or unquoted);
        // a BIMI logo must be completely self-contained
        if (preg_match('/\b(href|xlink:href)\s*=/i', $svgContent)) {
            $result['result'] = false;
            $result['errors'][] = 'Invalid SVG: External links or references are not allowed.';
        }
        // Check for scripts
        if (preg_match('/<script|<\/script>/is', $svgContent)) {
            $result['result'] = false;
            $result['errors'][] = 'Invalid SVG: Scripts are not allowed.';
        }
        // Check for animation elements (consider adding more as needed)
        if (preg_match('/<animate|<\/animate>/is', $svgContent)) {
            $result['result'] = false;
            $result['errors'][] = 'Invalid SVG: Animations are not allowed.';
        }
        // Check for inline event handler attributes (e.g. onload=, onerror=),
        // which execute script even without a <script> element
        if (preg_match('/on[a-z]+\s*=/i', $svgContent)) {
            $result['result'] = false;
            $result['errors'][] = 'Invalid SVG: Event handler attributes are not allowed.';
        }
        // Check for elements that can embed foreign content, reference other
        // documents or trigger behaviour (all bypasses of the checks above)
        if (preg_match('/<\s*(foreignObject|set|use|image|audio|video|iframe|embed|object|link|meta|handler|discard|animateColor|animation|cursor)\b/i', $svgContent)) {
            $result['result'] = false;
            $result['errors'][] = 'Invalid SVG: This element is not allowed in a BIMI logo.';
        }
        // Check for script-bearing URI schemes anywhere in the document
        if (preg_match('/(javascript|vbscript)\s*:/i', $svgContent)) {
            $result['result'] = false;
            $result['errors'][] = 'Invalid SVG: Script-bearing URIs are not allowed.';
        }
        // Check for x and y attributes on the <svg> element
        if (preg_match('/<svg\s+[^>]*?\W(x|y)\s*=\s*["\'][^>]*?["\']/i', $svgContent)) {
            $result['result'] = false;
            $result['errors'][] = 'Invalid SVG: "x" and "y" attributes are not allowed on the <svg> element.';
        }

        return $result;
      }

    public function findOwnedBy(array $criteria, ?array $orderBy = null, $limit = null, $offset = null)
    {
        $domains = array();
        foreach ($criteria as $criterion) {
            if(is_int($criterion)) {
                $domains[] = $criterion;
            }
        }
        if(empty($domains)) {
            // A user without any assigned domain must not be able to see
            // (or count) domains belonging to other users.
            return array();
        }
        $qb = $this->createQueryBuilder('d');
        $qb->andWhere('d.id IN (:domains)')
        ->setParameter('domains', $domains);
        if(!is_null($orderBy)) {
            foreach($orderBy as $key => $value) {
                $qb->addOrderBy('d.'.$key, $value);
            }
        }
        if(!empty($limit)) {
            $qb->setMaxResults($limit);
        }
        if(!empty($offset)) {
            $qb->setFirstResult($offset);
        }
        return $qb->getQuery()->getResult();
    }

    public function findFormSelectedDomains($options): array
    {
        if(array_key_exists('data', $options) && $options["data"]->getId() != null) {
            return $this->findSelectedDomains($options["data"]->getId());
        } else {
            return array();
        }
    }

    public function findSelectedDomains($user_id): array
    {
        $ids = array();
        $user = $this->usersRepository->find($user_id);
        if(is_null($user)) {
            return array();
        }
        foreach($user->getDomains() as $domain) {
            $ids[] = $domain->getId();
        }
        if(empty($ids)) {
            // Avoid an invalid "IN ()" clause for users without domains
            return array();
        }

        return $this->createQueryBuilder('d')
            ->andWhere("d.id IN (:ids)")
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult()
        ;
    }

    public function getTotalRows(?array $domainIds = null): int
    {
        $qb = $this->createQueryBuilder('d')
            ->select('count(d.id)');

        if(!is_null($domainIds)) {
            if(empty($domainIds)) {
                return 0;
            }
            $qb->andWhere('d.id IN (:ids)')
            ->setParameter('ids', $domainIds);
        }

        return $qb->getQuery()
            ->getOneOrNullResult()[1]
        ;
    }
}
