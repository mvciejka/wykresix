<?php
namespace App\Controller;

use App\Entity\{PomiarCisnienia, PomiarTetna, Uzytkownik};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class PomiarController extends AbstractController
{
    private const TYPES = ['cisnienie' => PomiarCisnienia::class, 'tetno' => PomiarTetna::class];
    private const FIELDS = ['cisnienie' => ['cisnienie_skurczowe'=>'Skurczowe (mmHg)', 'cisnienie_rozkurczowe'=>'Rozkurczowe (mmHg)'], 'tetno'=>['tetno'=>'Tętno (bpm)']];

    private function date(string $value, string $format): ?\DateTime
    {
        $date = \DateTime::createFromFormat('!'.$format, $value);
        return $date && $date->format($format) === $value ? $date : null;
    }

    #[Route('/pomiary', name: 'app_pomiary', methods: ['GET'])]
    public function index(Request $request, #[CurrentUser] Uzytkownik $user, EntityManagerInterface $em): Response
    {
        $filters = $request->query->all();
        $errors = [];
        $dates = []; $values = [];
        foreach (['od','do'] as $key) {
            $raw = $filters[$key] ?? '';
            if ($raw === '') continue;
            $dates[$key] = is_string($raw) ? $this->date($raw, 'Y-m-d') : null;
            if (!$dates[$key]) $errors[] = 'Niepoprawna data: '.$key;
        }
        if (isset($dates['od'], $dates['do']) && $dates['od'] > $dates['do']) $errors[] = 'Data od nie może być późniejsza niż do.';
        foreach (self::FIELDS as $fields) foreach ($fields as $field => $label) {
            foreach (['min','max'] as $bound) {
                $key = $field.'_'.$bound; $raw = $filters[$key] ?? '';
                if ($raw === '') continue;
                $v = is_scalar($raw) ? filter_var($raw, FILTER_VALIDATE_INT) : false;
                if ($v === false || $v < 0) $errors[] = 'Niepoprawna wartość: '.$label;
                else $values[$key] = $v;
            }
            if (isset($values[$field.'_min'], $values[$field.'_max']) && $values[$field.'_min'] > $values[$field.'_max']) $errors[] = 'Minimum przekracza maksimum: '.$label;
        }
        $rows = ['cisnienie'=>[], 'tetno'=>[]];
        if (!$errors) foreach (self::TYPES as $type => $class) {
            $qb = $em->getRepository($class)->createQueryBuilder('p')->andWhere('p.uzytkownik_id = :uid')->setParameter('uid', $user->getId());
            if (isset($dates['od'])) $qb->andWhere('p.data_pomiaru >= :od')->setParameter('od', $dates['od']);
            if (isset($dates['do'])) $qb->andWhere('p.data_pomiaru < :do')->setParameter('do', (clone $dates['do'])->modify('+1 day'));
            foreach (self::FIELDS[$type] as $field => $label) foreach (['min'=>'>=', 'max'=>'<='] as $bound => $op) {
                $key = $field.'_'.$bound;
                if (isset($values[$key])) $qb->andWhere("p.$field $op :$key")->setParameter($key, $values[$key]);
            }
            foreach ($qb->orderBy('p.data_pomiaru','DESC')->addOrderBy('p.id','DESC')->getQuery()->getResult() as $p) {
                $row = ['id'=>$p->getId(), 'data'=>$p->getDataPomiaru()->format('Y-m-d H:i:s'), 'time'=>$p->getDataPomiaru()->getTimestamp()*1000];
                if ($type === 'cisnienie') $row += ['cisnienie_skurczowe'=>$p->getCisnienieSkurczowe(), 'cisnienie_rozkurczowe'=>$p->getCisnienieRozkurczowe()];
                else $row['tetno'] = $p->getTetno();
                $rows[$type][] = $row;
            }
        }
        return $this->render('pomiar/index.html.twig', ['rows'=>$rows,'fields'=>self::FIELDS,'filters'=>array_filter($filters,'is_string'),'errors'=>$errors]);
    }

    #[Route('/pomiary/{type}/nowy', name: 'app_pomiar_new', methods: ['GET','POST'])]
    #[Route('/pomiary/{type}/{id}/edycja', name: 'app_pomiar_edit', requirements: ['id'=>'\d+'], methods: ['GET','POST'])]
    public function edit(string $type, Request $request, #[CurrentUser] Uzytkownik $user, EntityManagerInterface $em, ValidatorInterface $validator, ?int $id = null): Response
    {
        $class = self::TYPES[$type] ?? throw $this->createNotFoundException();
        $p = $id === null ? new $class() : $em->getRepository($class)->findOneBy(['id'=>$id,'uzytkownik_id'=>$user->getId()]);
        if (!$p) throw $this->createNotFoundException();
        $p->setUzytkownikId($user->getId());
        $data = ['data_pomiaru'=>($p->getDataPomiaru() ?? new \DateTime())->format('Y-m-d\TH:i')];
        if ($type === 'cisnienie') $data += ['cisnienie_skurczowe'=>$p->getCisnienieSkurczowe(),'cisnienie_rozkurczowe'=>$p->getCisnienieRozkurczowe()];
        else $data['tetno']=$p->getTetno();
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('pomiar_'.$type.'_'.$id, $request->request->getString('_token'))) throw $this->createAccessDeniedException();
            foreach (array_keys($data) as $key) $data[$key] = $request->request->getString($key);
            $date = $this->date($data['data_pomiaru'], 'Y-m-d\TH:i');
            if (!$date) $errors[] = 'Podaj poprawną datę.';
            else $p->setDataPomiaru($date);
            foreach (self::FIELDS[$type] as $field=>$label) {
                $v = filter_var($data[$field], FILTER_VALIDATE_INT);
                if ($v === false) { $errors[] = 'Podaj liczbę całkowitą: '.$label; continue; }
                match ($field) {'cisnienie_skurczowe'=>$p->setCisnienieSkurczowe($v), 'cisnienie_rozkurczowe'=>$p->setCisnienieRozkurczowe($v), 'tetno'=>$p->setTetno($v)};
            }
            if (!$errors) foreach ($validator->validate($p) as $error) $errors[] = $error->getPropertyPath().': '.$error->getMessage();
            if (!$errors) {
                $em->persist($p); $em->flush();
                $this->addFlash('success','Zapisano pomiar.');
                return $this->redirectToRoute('app_pomiary');
            }
        }
        return $this->render('pomiar/form.html.twig',['type'=>$type,'id'=>$id,'fields'=>self::FIELDS[$type],'data'=>$data,'errors'=>$errors]);
    }

    #[Route('/pomiary/{type}/{id}/usun', name: 'app_pomiar_delete', requirements: ['id'=>'\d+'], methods: ['POST'])]
    public function delete(string $type, int $id, Request $request, #[CurrentUser] Uzytkownik $user, EntityManagerInterface $em): Response
    {
        $class = self::TYPES[$type] ?? throw $this->createNotFoundException();
        $p = $em->getRepository($class)->findOneBy(['id'=>$id,'uzytkownik_id'=>$user->getId()]);
        if (!$p) throw $this->createNotFoundException();
        if (!$this->isCsrfTokenValid('delete_'.$type.'_'.$id, $request->request->getString('_token'))) throw $this->createAccessDeniedException();
        $em->remove($p); $em->flush();
        $this->addFlash('success','Usunięto pomiar.');
        return $this->redirectToRoute('app_pomiary');
    }
}
