<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Pagination\Paginator;
use Doctrine\ORM\Query;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\TwigComponent\Attribute\PostMount;
use Symfony\Component\Uid\Uuid;

/**
 * Shared page-navigation state for *ListComponent Live Components.
 * Requires the using class to have an AppSettings $appSettings property.
 */
trait PaginatedListTrait
{
    #[LiveProp(writable: true)]
    public int $page = 1;

    #[LiveAction]
    public function setPage(#[LiveArg] int $page): void
    {
        $this->page = max(1, $page);
    }

    #[LiveAction]
    public function resetPage(): void
    {
        $this->page = 1;
    }

    /**
     * Los filtros viajan en la URL (`url: true`), así que cualquiera puede escribir en ellos: un id de filtro que no es un UUID
     * (un enlace mal copiado, una URL inventada) se descarta y el listado se muestra sin ese filtro, en vez de fallar al
     * convertirlo para la consulta. Se hace después de aplicar la URL al montar y tras cada petición del componente.
     */
    #[PostMount]
    #[PostHydrate]
    public function dropInvalidIdFilters(): void
    {
        foreach (self::ID_FILTER_PROPS as $prop) {
            if (!property_exists($this, $prop) || !is_string($this->{$prop})) {
                continue;
            }
            $value = trim($this->{$prop});
            if ($value !== '' && $value !== self::NO_VALUE_FILTER && !Uuid::isValid($value)) {
                $this->{$prop} = '';
            }
        }
    }

    /** Filtros que guardan el id de una entidad. */
    private const array ID_FILTER_PROPS = ['groupId', 'typeId', 'reasonId', 'teacherId', 'priorityId', 'categoryId', 'resourceId', 'userId', 'centreId', 'yearId'];

    /** Valor especial que algunos filtros de id admiten («sin prioridad» en las incidencias). */
    private const string NO_VALUE_FILTER = 'none';

    /**
     * @template T of object
     * @param Query<null, T> $query
     * @return Paginator<T>
     */
    private function paginate(Query $query): Paginator
    {
        return Paginator::fromQuery($query, max(1, $this->page), $this->appSettings->getInt('page.size'));
    }
}
