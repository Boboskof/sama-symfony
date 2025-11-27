<?php

namespace App\Controller;

use App\Entity\AuditLog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/audit')]
#[IsGranted('ROLE_USER')]
class AuditQueryController extends AbstractController
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    #[Route('/search', name: 'api_audit_search', methods: ['GET'])]
    public function search(Request $request): Response
    {
        $userId = $request->query->get('user_id');
        $action = $request->query->get('action');
        $entityType = $request->query->get('entity_type');
        $dateFrom = $request->query->get('date_from');
        $dateTo = $request->query->get('date_to');
        $patientId = $request->query->get('patient_id');
        $excludeRole = $request->query->get('exclude_role'); // e.g. ROLE_FORMATEUR or comma-separated
        // Pagination: page/per_page (limite héritée: limit)
        $page = max(1, (int)$request->query->get('page', 1));
        $perPage = (int)$request->query->get('per_page', 30);
        // rétro-compatibilité avec `limit`
        $limitParam = $request->query->get('limit');
        if ($limitParam !== null) {
            $perPage = (int)$limitParam;
        }
        $includeSystem = filter_var($request->query->get('include_system', 'false'), FILTER_VALIDATE_BOOLEAN);

        $qb = $this->em->getRepository(AuditLog::class)->createQueryBuilder('a')
            ->leftJoin('a.user', 'u')->addSelect('u')
            ->orderBy('a.createdAt', 'DESC');

        if ($userId) {
            $qb->andWhere('u.id = :uid')->setParameter('uid', $userId);
        }
        if ($action) {
            $qb->andWhere('a.action = :act')->setParameter('act', $action);
        }
        if ($entityType) {
            $qb->andWhere('a.entityType LIKE :etype')->setParameter('etype', '%'.$entityType.'%');
        }
        if ($dateFrom) {
            $qb->andWhere('a.createdAt >= :df')->setParameter('df', new \DateTimeImmutable($dateFrom));
        }
        if ($dateTo) {
            $qb->andWhere('a.createdAt <= :dt')->setParameter('dt', new \DateTimeImmutable($dateTo));
        }

        // Filtre patient_id via payload JSON (MVP: LIKE sur texte JSON)
        if ($patientId) {
            $qb->andWhere("COALESCE(CAST(a.payload AS string), '') LIKE :pneedle")->setParameter('pneedle', '%'.$patientId.'%');
        }

        // Exclure des rôles utilisateurs (ex: formateur)
        if ($excludeRole) {
            $roles = array_filter(array_map('trim', explode(',', $excludeRole)));
            if (!empty($roles)) {
                $qb->andWhere('u.primaryRole NOT IN (:exRoles)')->setParameter('exRoles', $roles);
            }
        }

        // Exclure les logs système par défaut
        if (!$includeSystem) {
            $qb->andWhere('a.user IS NOT NULL')
               ->andWhere('a.action NOT IN (:sysActions)')
               ->setParameter('sysActions', ['API_REQUEST', 'SystemEvent']);
        }

        $qb->setFirstResult(($page - 1) * $perPage)->setMaxResults($perPage);
        $result = $qb->getQuery()->getResult();

        return $this->json([
            'data' => $result,
            'page' => $page,
            'per_page' => $perPage
        ], 200, [], ['groups' => ['audit_log:list']]);
    }

    #[Route('/stats', name: 'api_audit_stats', methods: ['GET'])]
    public function stats(Request $request): Response
    {
        $dateFrom = $request->query->get('date_from');
        $dateTo = $request->query->get('date_to');
        $conn = $this->em->getConnection();

        $params = [];
        $where = [];
        if ($dateFrom) {
            $where[] = 'created_at >= :df';
            $params['df'] = $dateFrom;
        }
        if ($dateTo) {
            $where[] = 'created_at <= :dt';
            $params['dt'] = $dateTo;
        }
        $whereSql = empty($where) ? '' : ('WHERE '.implode(' AND ', $where));

        $sql = "
            SELECT action, entity_type, COUNT(*) as cnt
            FROM audit_logs
            $whereSql
            GROUP BY action, entity_type
            ORDER BY cnt DESC
        ";
        $rows = $conn->executeQuery($sql, $params)->fetchAllAssociative();

        $sqlUsers = "
            SELECT COALESCE(user_id::text, 'null') as user_id, COUNT(*) as cnt
            FROM audit_logs
            $whereSql
            GROUP BY user_id
            ORDER BY cnt DESC
        ";
        $rowsUsers = $conn->executeQuery($sqlUsers, $params)->fetchAllAssociative();

        return $this->json([
            'by_action_entity' => $rows,
            'by_user' => $rowsUsers
        ]);
    }

    #[Route('/export', name: 'api_audit_export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        $dateFrom = $request->query->get('date_from');
        $dateTo = $request->query->get('date_to');
        $conn = $this->em->getConnection();
        $params = [];
        $where = [];
        if ($dateFrom) {
            $where[] = 'created_at >= :df';
            $params['df'] = $dateFrom;
        }
        if ($dateTo) {
            $where[] = 'created_at <= :dt';
            $params['dt'] = $dateTo;
        }
        $whereSql = empty($where) ? '' : ('WHERE '.implode(' AND ', $where));

        $sql = "
            SELECT created_at, action, entity_type, entity_id, user_id::text as user_id, ip,
                   payload::text as payload, message
            FROM audit_logs
            $whereSql
            ORDER BY created_at DESC
        ";
        $rows = $conn->executeQuery($sql, $params)->fetchAllAssociative();

        $csv = fopen('php://temp', 'w+');
        fputcsv($csv, ['created_at','action','entity_type','entity_id','user_id','ip','payload','message']);
        foreach ($rows as $r) {
            fputcsv($csv, [$r['created_at'],$r['action'],$r['entity_type'],$r['entity_id'],$r['user_id'],$r['ip'],$r['payload'],$r['message']]);
        }
        rewind($csv);
        $content = stream_get_contents($csv);

        return new Response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="audit_export.csv"'
        ]);
    }
}
