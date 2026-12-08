<?php
namespace App\Controller;

use App\Entity\{PomiarCisnienia, PomiarTetna, Uzytkownik};
use App\Service\FiltryPomiarow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response, StreamedResponse};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class MockController extends AbstractController
{
    public function __construct(private EntityManagerInterface $em, private FiltryPomiarow $filter) {}

    private function user(): Uzytkownik
    {
        $user = $this->getUser();
        if (!$user instanceof Uzytkownik) throw $this->createAccessDeniedException();
        return $user;
    }

    private function repo(string $kind): \Doctrine\ORM\EntityRepository
    {
        return $this->em->getRepository($kind === 'tetno' ? PomiarTetna::class : PomiarCisnienia::class);
    }

    private function rows(string $kind, array $filters = []): array
    {
        $qb = $this->repo($kind)->createQueryBuilder('p')
            ->andWhere('p.uzytkownik_id = :owner')->setParameter('owner', $this->user()->getId());
        foreach (['from' => '>=', 'to' => '<'] as $key => $op) {
            if (!empty($filters[$key])) {
                $date = new \DateTime($filters[$key]);
                if ($key === 'to') $date->modify('+1 day');
                $qb->andWhere("p.data_pomiaru $op :$key")->setParameter($key, $date);
            }
        }
        $fields = $kind === 'tetno' ? ['pulse' => 'tetno'] : ['sys' => 'cisnienie_skurczowe', 'dia' => 'cisnienie_rozkurczowe'];
        foreach ($fields as $prefix => $field) {
            foreach (['Min' => '>=', 'Max' => '<='] as $suffix => $op) {
                $key = $prefix.$suffix;
                if (($filters[$key] ?? '') !== '') $qb->andWhere("p.$field $op :$key")->setParameter($key, (int)$filters[$key]);
            }
        }
        return $qb->orderBy('p.data_pomiaru', 'ASC')->addOrderBy('p.id', 'ASC')->getQuery()->getResult();
    }

    private function row(string $kind, int $id): object
    {
        $row = $this->repo($kind)->findOneBy(['id' => $id, 'uzytkownik_id' => $this->user()->getId()]);
        if (!$row) throw $this->createNotFoundException();
        return $row;
    }

    private function csrf(Request $r, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $r->request->getString('_token'))) throw $this->createAccessDeniedException();
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(): Response { return $this->render('mock/home.html.twig'); }

    #[Route('/pomiary/{kind}/dodaj', name: 'app_mock_add', requirements: ['kind'=>'cisnienie|tetno'], methods: ['GET','POST'])]
    #[Route('/pomiary/{kind}/{id}/zmien', name: 'app_measurement_update', requirements: ['kind'=>'cisnienie|tetno','id'=>'\d+'], methods: ['GET','POST'])]
    public function add(string $kind, Request $r, ?int $id = null): Response
    {
        $pulse = $kind === 'tetno';
        $row = $id === null ? ($pulse ? new PomiarTetna() : new PomiarCisnienia()) : $this->row($kind, $id);
        $last = $this->repo($kind)->findOneBy(['uzytkownik_id'=>$this->user()->getId()], ['data_pomiaru'=>'DESC','id'=>'DESC']);
        $values = ['date'=>($row->getDataPomiaru() ?? new \DateTime())->format('Y-m-d'), 'time'=>($row->getDataPomiaru() ?? new \DateTime())->format('H:i'), 'pulse'=>$pulse ? $row->getTetno() : '', 'sys'=>$pulse ? '' : $row->getCisnienieSkurczowe(), 'dia'=>$pulse ? '' : $row->getCisnienieRozkurczowe()];
        $errors = [];
        if ($r->isMethod('POST')) {
            $this->csrf($r, 'measurement_'.$kind.'_'.($id ?? 'new'));
            foreach ($values as $key => $value) $values[$key] = $r->request->getString($key);
            $raw = $values['date'].' '.$values['time'];
            $date = \DateTime::createFromFormat('!Y-m-d H:i', $raw);
            if (!$date || $date->format('Y-m-d H:i') !== $raw || $date > new \DateTime()) $errors[] = 'Podaj poprawną datę i godzinę, nie z przyszłości.';
            $numbers = $pulse ? ['pulse'=>[20,300]] : ['sys'=>[40,300], 'dia'=>[20,200]];
            foreach ($numbers as $key=>[$min,$max]) if (filter_var($values[$key], FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min,'max_range'=>$max]]) === false) $errors[] = "Podaj liczbę całkowitą z zakresu {$min}–{$max}.";
            if (!$pulse && (int)$values['sys'] <= (int)$values['dia']) $errors[] = 'Skurczowe musi być większe od rozkurczowego.';
            if (!$errors) {
                $row->setUzytkownikId($this->user()->getId())->setDataPomiaru($date);
                if ($pulse) $row->setTetno((int)$values['pulse']);
                else $row->setCisnienieSkurczowe((int)$values['sys'])->setCisnienieRozkurczowe((int)$values['dia']);
                $this->em->persist($row); $this->em->flush();
                $this->addFlash('success', $id === null
                    ? 'Pomiar został pomyślnie zapisany.'
                    : 'Zmiany zostały pomyślnie zapisane.');
                return $this->redirectToRoute('app_mock_edit', ['kind'=>$kind]);
            }
        }
        return $this->render('mock/add.html.twig', compact('kind','id','last','values','errors'));
    }

    #[Route('/pomiary/{kind}/{id}/usun', name: 'app_measurement_delete', requirements: ['kind'=>'cisnienie|tetno','id'=>'\d+'], methods: ['POST'])]
    public function delete(string $kind, int $id, Request $r): Response
    {
        $this->csrf($r, 'delete_'.$kind.'_'.$id);
        $this->em->remove($this->row($kind,$id)); $this->em->flush();
        $this->addFlash('success','Pomiar został pomyślnie usunięty.');
        return $this->redirectToRoute('app_mock_edit',['kind'=>$kind]);
    }

    #[Route('/pomiary/{kind}/edycja', name: 'app_mock_edit', requirements: ['kind'=>'cisnienie|tetno'], methods: ['GET'])]
    #[Route('/pomiary/{kind}/wykres', name: 'app_mock_chart', requirements: ['kind'=>'cisnienie|tetno'], methods: ['GET'])]
    public function view(string $kind, Request $r): Response
    {
        [$filters,$errors] = $this->filter->read($r,$kind);
        $rows = $errors ? [] : $this->rows($kind,$filters);
        $chart = $r->attributes->get('_route') === 'app_mock_chart';
        $data = array_map(fn($p)=>['date'=>$p->getDataPomiaru()->format('d.m.Y H:i'),'values'=>$kind==='tetno'?[$p->getTetno()]:[$p->getCisnienieSkurczowe(),$p->getCisnienieRozkurczowe()]],$rows);
        return $this->render($chart?'mock/chart.html.twig':'mock/edit.html.twig', ['kind'=>$kind,'filters'=>$filters,'errors'=>$errors,'rows'=>array_reverse($rows),'data'=>$data,'goals'=>$this->user()->getMeasurementGoals()[$kind] ?? []]);
    }

    #[Route('/pomiary/{kind}/cele', name: 'app_measurement_goals', requirements: ['kind'=>'cisnienie|tetno'], methods: ['POST'])]
    public function goals(string $kind, Request $r): Response
    {
        $this->csrf($r,'goals_'.$kind);
        $goals = $this->user()->getMeasurementGoals();
        $values = [];
        foreach ($kind==='tetno'?['pulse'=>[20,300]]:['sys'=>[40,300],'dia'=>[20,200]] as $key=>[$min,$max]) {
            $v = $r->request->getString($key);
            if ($v === '') continue;
            if (filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]])===false) { $this->addFlash('error','Nieprawidłowa wartość celu.'); return $this->redirectToRoute('app_mock_chart',['kind'=>$kind]); }
            $values[$key]=(int)$v;
        }
        if (isset($values['sys'],$values['dia']) && $values['sys'] <= $values['dia']) $this->addFlash('error','Cel skurczowy musi być większy od rozkurczowego.');
        else { $goals[$kind]=$values; $this->user()->setMeasurementGoals($goals); $this->em->flush(); $this->addFlash('success', 'Wartości docelowe zostały zapisane.'); }
        return $this->redirectToRoute('app_mock_chart',['kind'=>$kind]);
    }

    #[Route('/pomiary/{kind}/eksport', name: 'app_measurement_export', requirements: ['kind'=>'cisnienie|tetno'], methods: ['GET'])]
    public function export(string $kind): Response
    {
        $rows=$this->rows($kind);
        return new StreamedResponse(function() use ($rows,$kind) {
            $out=fopen('php://output','w');
            fputcsv($out,$kind==='tetno'?['Data','Tetno']:['Data','Skurczowe','Rozkurczowe'],';','"','');
            foreach ($rows as $p) fputcsv($out,array_merge([$p->getDataPomiaru()->format('Y-m-d H:i')],$kind==='tetno'?[$p->getTetno()]:[$p->getCisnienieSkurczowe(),$p->getCisnienieRozkurczowe()]),';','"','');
            fclose($out);
        },200,['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="pomiary-'.$kind.'.csv"']);
    }
}
