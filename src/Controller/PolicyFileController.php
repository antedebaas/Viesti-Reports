<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use App\Entity\Domains;

class PolicyFileController extends AbstractController
{
    private $em;
    private $translator;

    public function __construct(EntityManagerInterface $em, TranslatorInterface $translator)
    {
        $this->em = $em;
        $this->translator = $translator;
    }

    #[Route('/.well-known/mta-sts.txt', name: 'app_policy_file')]
    public function policyfile(Request $request, EntityManagerInterface $em): Response
    {
        // Anchor the pattern so that hosts like "notmta-sts.evil.com" cannot
        // resolve to the policy of "evil.com"
        if (!preg_match('/^mta-sts\.(.+)/', $request->getHost(), $matches)) {
            $response = $this->render('policy_file/empty.txt.twig');
            $response->setContent(str_replace("\n", "\r\n", $response->getContent()));
            $response->headers->set('Content-Type', 'text/plain');
            return $response;
        }
        $domainname = $matches[1];

        $repository = $this->em->getRepository(Domains::class);
        $domain = $repository->findOneBy(array('fqdn' => $domainname));

        $mxnames = array();
        if($domain) {
            foreach($domain->getMxRecords() as $mxrecord) {
                if($mxrecord->isInSTS()) {
                    $mxnames[] = $mxrecord->getName();
                }
            }

            $response = $this->render('policy_file/mta-sts.txt.twig', [
                'version' => $domain->getStsVersion(),
                'mode' => $domain->getStsMode(),
                'max_age' => $domain->getStsMaxAge(),
                'mxnames' => $mxnames
            ]);
        } else {
            $response = $this->render('policy_file/empty.txt.twig');
        }
        $response->setContent(str_replace("\n", "\r\n", $response->getContent()));
        $response->headers->set('Content-Type', 'text/plain');
        return $response;
    }

    #[Route('/.well-known/bimi/logo.svg', name: 'app_bimi_svg_file')]
    public function bimisvgfile(Request $request, EntityManagerInterface $em): Response
    {
        preg_match('/(?:bimi\.)+(.*)/', $request->getHost(), $matches);
        $domainname = $matches[1];

        $repository = $this->em->getRepository(Domains::class);
        $domain = $repository->findOneBy(array('fqdn' => $domainname));

        if($domain) {
            $logo = $domain->getBimiSVGFile();
            if(!is_null($logo)) {
                $response = new Response($domain->getBimiSVGFile(), 200, [
                    'Content-Type' => 'image/svg+xml',
                    // Never allow script execution or MIME sniffing for served SVG files
                    'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; script-src 'none'",
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            } else {
                $response = $this->render('base/error.html.twig', ['page' => array('title'=> $this->translator->trans('Not found')), 'message' => $this->translator->trans('Not found')]);
            }
        } else {
            $response = $this->render('base/error.html.twig', ['page' => array('title'=> $this->translator->trans('Not found')), 'message' => $this->translator->trans('Not found')]);
        }
        
        return $response;
    }

    #[Route('/.well-known/bimi/vmc.pem', name: 'app_bimi_vmc_file')]
    public function bimivmcfile(Request $request, EntityManagerInterface $em): Response
    {
        preg_match('/(?:bimi\.)+(.*)/', $request->getHost(), $matches);
        $domainname = $matches[1];

        $repository = $this->em->getRepository(Domains::class);
        $domain = $repository->findOneBy(array('fqdn' => $domainname));

        if($domain) {
            $logo = $domain->getBimiVMCFile();
            if(!is_null($logo)) {
                $response = new Response($domain->getBimiVMCFile(), 200, ['Content-Type' => 'application/x-pem-file', 'X-Content-Type-Options' => 'nosniff']);
            } else {
                $response = $this->render('base/error.html.twig', ['page' => array('title'=> 'Not found'), 'message' => 'Not found']);
            }
        } else {
            $response = $this->render('base/error.html.twig', ['page' => array('title'=> 'Not found'), 'message' => 'Not found']);
        }
        
        return $response;
    }

    #[Route('/autodiscover/autodiscover.xml', name: 'app_autodiscover_file')]
    public function autodiscoverfile(Request $request, EntityManagerInterface $em): Response
    {
        $domain = str_replace("autodiscover.", "", $request->getHost());
        $domain = str_replace("autoconfig.", "", $domain);
        $repository = $this->em->getRepository(Domains::class);
        $domain = $repository->findOneBy(array('fqdn' => $domain));
        if($domain) {
            // Read at most 64 KiB of the request body to prevent memory exhaustion
            $body = file_get_contents("php://input", false, null, 0, 65536);
            preg_match("/\<EMailAddress\>(.*?)\<\/EMailAddress\>/", $body, $matches);
            if(!array_key_exists('1', $matches)) {
                $matches[1] = "";
            }

            $response = $this->render('policy_file/autodiscover.xml.twig', [
                'loginname' => $matches[1],
                'mailsubdomain' => $domain->getMailhost(),
            ]);
        } else {
            $response = $this->render('policy_file/autodiscover.xml.twig', [
                'loginname' => "",
                'mailsubdomain' => ""
            ]);
        }

        $response->headers->set('Content-Type', 'application/xml');
        return $response;
    }
}
