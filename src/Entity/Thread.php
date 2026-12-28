<?php

namespace Base\Entity;

use App\Entity\User;
use App\Entity\Thread\Tag;
use App\Entity\Thread\Like;
use App\Entity\Thread\Mention;
use Base\Database\Attribute\Alias;

use Base\Database\Attribute\OrderColumn;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

use Base\Validator\Constraints as AssertBase;

use Base\Database\Attribute\DiscriminatorEntry;
use Base\Database\Attribute\GenerateUuid;
use Base\Database\Attribute\Timestamp;
use Base\Database\Attribute\Slugify;
use Base\Database\Attribute\Hierarchify;
use Base\Database\Attribute\Cache;
use Base\Database\Attribute\Trasheable;
use Base\Database\Attribute\Versionable;
use Base\Enum\ThreadState;

use Base\Traits\BaseTrait;
use Base\Contract\Link;
use Base\Contract\Runtime;
use Base\Service\Model\Duration;
use Base\Database\Entity\Extension\TranslatableInterface;
use Base\Database\Entity\Extension\TrasheableTrait;
use Base\Entity\Thread\Taxon;
use Base\Service\Model\CacheableInterface;
use Base\Service\Model\IconizeInterface;
use Base\Service\Model\GraphInterface;
use Base\Enum\WorkflowState;
use Base\Mapping as ORM;
use Base\Repository\ThreadRepository;
use DateTime;

use Base\Traits\CacheableTrait;
use ApiPlatform\Metadata\ApiResource;
use Base\Database\Entity\Extension\TranslatableAliasTrait;

#[ORM\Entity(repositoryClass:ThreadRepository::class)]
#[ORM\InheritanceType( "JOINED" )]
#[ORM\DiscriminatorColumn( name: "class", type: "string" )]
#[DiscriminatorEntry( value: "common" )]

#[Cache(usage:"NONSTRICT_READ_WRITE", associations:"ALL")]
#[Hierarchify(null, separator: "/" )]
#[Trasheable]

#[ApiResource]
class Thread implements TranslatableInterface, IconizeInterface, GraphInterface, CacheableInterface
{
    use BaseTrait;
    use TrasheableTrait;
    use TranslatableAliasTrait;

    use CacheableTrait { CacheableTrait::__toKey as __toDefaultKey; }
    public function __toKey(mixed ...$variadic): string
    {
        $variadic[] = $this->getId();
        $variadic[] = $this->getUpdatedAt();
        return $this->__toDefaultKey(...$variadic);
    }

    public function __iconize(): ?array
    {
        return $this->getPrimaryTag() && $this->getPrimaryTag()->getIcon() ? [$this->getPrimaryTag()->getIcon()] : null;
    }

    public static function __iconizeStatic(): ?array
    {
        return ["fa-solid fa-box"];
    }

    /**
     * Its title, its slug, else what its class is called (the Nouns contract,
     * C4b: Base\Service\Translator::transEntity()'s answer under Symfony).
     *
     * @return string|null
     */
    public function __toString()
    {
        return $this->getTitle() ?? $this->getSlug() ?? Runtime::nouns()->entity(static::class);
    }

    /**
     * Its page's address: none for a thread as the core knows it - the core
     * has no route showing one. A thread that has a page (a blog's Post, a
     * forum's Topic...) says where, overriding this with the same signature.
     * It is not a LinkableInterface for that: a bare thread links nowhere.
     * Before, a core Thread had no __toLink() at all, and a member's profile
     * listing one failed.
     */
    public function __toLink(array $routeParameters = [], int $referenceType = Link::ABSOLUTE_PATH): ?string
    {
        return null;
    }

    public function __construct(?User $owner = null, ?Thread $parent = null, ?string $title = null, ?string $slug = null)
    {
        $this->tags = new ArrayCollection();
        $this->children = new ArrayCollection();
        $this->followers = new ArrayCollection();
        $this->mentions = new ArrayCollection();
        $this->likes = new ArrayCollection();
        $this->owners = new ArrayCollection();
        $this->connexes = new ArrayCollection();
        $this->taxa = new ArrayCollection();
        $this->translations = new ArrayCollection();

        $this->setParent($parent);
        $this->addOwner($owner);
        $this->setTitle($title);

        $this->setState(ThreadState::DRAFT);
        $this->setWorkflow(WorkflowState::APPROVED); // This will be changed, if spam checker enabled in subclass

        $this->slug = $slug;
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type:"integer")]
    protected $id;
    public function getId(): ?int
    {
        return $this->id;
    }

    #[ORM\Column(type:"string", unique:true)]
    #[GenerateUuid(version:4)]
    protected $uuid;

    /**
     * @return mixed
     */
    public function getUuid()
    {
        return $this->uuid;
    }

    #[ORM\ManyToOne(targetEntity:Thread::class, inversedBy:"children")]
    #[ORM\JoinColumn(onDelete:"SET NULL")]
    protected $parent;

    public function getParent(): ?self
    {
        return $this->parent;
    }

    public function setParent(?self $parent): self
    {
        $this->parent = $parent;
        if ($this->parent === null) {
            return $this;
        }

        $this->parent->addChild($this);
        return $this;
    }

    #[ORM\OneToMany(targetEntity:Thread::class, mappedBy:"parent", cascade:["persist"])]
    protected $children;

    public function getChildren(): Collection
    {
        return $this->children;
    }

    public function addChild(self $child): self
    {
        if (!$this->children->contains($child)) {
            $this->children[] = $child;
            $child->setParent($this);
        }

        return $this;
    }

    public function removeChild(self $child): self
    {
        if ($this->children->removeElement($child)) {
            // set the owning side to null (unless already changed)
            if ($child->getParent() === $this) {
                $child->setParent(null);
            }
        }

        return $this;
    }

    #[ORM\ManyToMany(targetEntity:Thread::class)]
    protected $connexes;

    public function getConnexes(): Collection
    {
        return $this->connexes;
    }

    /**
     * @return $this
     */
    public function addConnex($connex): self
    {
        if (!$this->connexes->contains($connex)) {
            $this->connexes[] = $connex;
        }

        return $this;
    }

    /**
     * @return $this
     */
    public function removeConnex($connex): self
    {
        $this->connexes->removeElement($connex);
        return $this;
    }

    #[ORM\Column(type:"string", length:255, unique:true)]
    #[Slugify(reference:"title")]
    #[Versionable]
    protected $slug;

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): self
    {
        $this->slug = $slug;
        return $this;
    }

    #[ORM\Column(type:"thread_state")]
    #[AssertBase\NotBlank(groups:["new", "edit"])]
    #[Versionable]
    protected $state;

    /**
     * @return mixed
     */
    public function getState()
    {
        return $this->state;
    }

    /**
     * @return $this
     */
    public function setState($state): self
    {
        $this->state = $state;
        if ($this->isPublished() && !$this->getPublishedAt()) {
            $this->setPublishedAt(new DateTime("now"));
        }

        return $this;
    }

    public function setIsPublished(bool $newState): self
    {
        $this->state = $newState ? ThreadState::PUBLISH : ThreadState::DRAFT;
        return $this;
    }

    public function isFuture(): bool
    {
        return str_starts_with($this->state, ThreadState::FUTURE);
    }

    public function isDeleted(): bool
    {
        return str_starts_with($this->state, ThreadState::DELETE);
    }

    public function isScheduled(): bool
    {
        return str_starts_with($this->state, ThreadState::FUTURE) && $this->publishedAt && !$this->isPublished();
    }

    public function isSecret(): bool
    {
        return str_starts_with($this->state, ThreadState::SECRET);
    }

    public function isPublished(null|\DateTimeInterface|string $within = null): bool
    {
        if ($within) {
            $within = $within instanceof \DateTimeInterface ? $within : new DateTime($within);
            return $this->isScheduled() && $this->publishedAt < $within;
        }

        return str_starts_with($this->state, ThreadState::PUBLISH);
    }

    /**
     * An administrator sees every thread; anyone else an approved, published,
     * not secret one. Asked of the Access contract (plan "omnibase
     * agnostique", C3e), not of BaseService: under Symfony the same
     * authorization checker (Omnibridge\Symfony\Contract\SecurityAccess).
     *
     * It also asked whether the owners contained the token storage's token -
     * a token compared with users, never one of them: never true, so dropped
     * with the token storage, the answers unchanged. Whether an owner should
     * see their own unpublished thread is a decision left for later (plan,
     * C3e).
     */
    public function isVisible(): bool
    {
        if (Runtime::access()->isGranted("ROLE_ADMIN")) {
            return true;
        }

        return $this->isApproved() && $this->isPublished() && !$this->isSecret();
    }

    public function isPublishable(): bool
    {
        if (!$this->publishedAt) {
            return false;
        }
        return $this->state == ThreadState::FUTURE && $this->getPublishTime() < 0;
    }

    #[ORM\Column(type:"workflow_state")]
    #[AssertBase\NotBlank(groups:["new", "edit"])]
    #[Versionable]
    protected $workflow;

    /**
     * @return bool
     */
    public function isApproved()
    {
        return $this->workflow == WorkflowState::APPROVED;
    }

    /**
     * @return mixed
     */
    public function getWorkflow()
    {
        return $this->workflow;
    }

    /**
     * @return $this
     */
    public function setWorkflow($workflow): self
    {
        $this->workflow = $workflow;
        return $this;
    }

    #[ORM\ManyToMany(targetEntity: User::class, inversedBy:"threads")]
    #[OrderColumn(orderBy: "ownerPositions")]
    protected $owners;
    protected $ownerPositions;

    /**
     * @param int $i
     * @return mixed|null
     */
    public function getOwner(int $i = 0)
    {
        return $this->getOwners()->get($i);
    }

    public function getOwners(): Collection
    {
        return $this->owners;
    }

    public function addOwner(?User $owner): self
    {
        if (!$owner) {
            return $this;
        }

        if (!$this->owners->contains($owner)) {
            $this->owners[] = $owner;
        }

        return $this;
    }

    public function removeOwner(?User $owner): self
    {
        $this->owners->removeElement($owner);

        return $this;
    }

    #[ORM\ManyToMany(targetEntity: User::class, inversedBy: "followedThreads")]
    protected $followers;

    public function getFollowers(): Collection
    {
        return $this->followers;
    }
    
    public function addFollower(User $follower): self
    {
        if (!$this->followers->contains($follower)) {
            $this->followers[] = $follower;
            $follower->addFollowedThread($this);
        }

        return $this;
    }

    public function removeFollower(User $follower): self
    {
        if ($this->followers->removeElement($follower)) {
            $follower->removeFollowedThread($this);
        }

        return $this;
    }

    #[ORM\ManyToMany(targetEntity: Tag::class, inversedBy:"threads", cascade:["persist"])]
    #[OrderColumn(orderBy: "tagPositions")]
    #[Versionable]
    protected $tags;
    protected $tagPositions;

    /**
     * @return false|mixed|null
     */
    public function getPrimaryTag()
    {
        $first = $this->tags->first();
        return ($first ?: null);
    }

    public function getSecondaryTags(): array
    {
        return $this->tags->slice(1);
    }

    public function getTags(): Collection
    {
        return $this->tags;
    }

    public function addTag(Tag $tag): self
    {
        if (!$this->tags->contains($tag)) {
            $this->tags[] = $tag;
        }

        return $this;
    }

    public function removeTag(?Tag $tag): self
    {
        $this->tags->removeElement($tag);

        return $this;
    }

    #[ORM\ManyToMany(targetEntity:Taxon::class, inversedBy:"threads", cascade:["persist"])]
    #[OrderColumn(orderBy:"taxonPositions")]
    #[Versionable]
    protected $taxa;
    protected $taxonPositions;

    public function getTaxa(): Collection
    {
        return $this->taxa;
    }

    public function getTaxonomy(): Collection
    {
        return $this->getTaxa();
    }

    /**
     * @return $this
     */
    public function addTaxon($taxon): self
    {
        if (!$this->taxa->contains($taxon)) {
            $this->taxa[] = $taxon;
        }

        return $this;
    }

    /**
     * @return $this
     */
    public function removeTaxon($taxon): self
    {
        $this->taxa->removeElement($taxon);
        return $this;
    }

    #[Alias(column: "taxa")]
    protected $taxons;

    #[ORM\OneToMany(targetEntity: Mention::class, mappedBy:"thread", orphanRemoval:true, cascade:["persist", "remove"])]
    protected $mentions;

    public function getMentions(): Collection
    {
        return $this->mentions;
    }

    public function addMention(Mention $mention): self
    {
        if (!$this->mentions->contains($mention)) {
            $this->mentions[] = $mention;
            $mention->setThread($this);
        }

        return $this;
    }

    public function removeMention(Mention $mention): self
    {
        if ($this->mentions->removeElement($mention)) {
            // set the owning side to null (unless already changed)
            if ($mention->getThread() === $this) {
                $mention->setThread(null);
            }
        }

        return $this;
    }

    #[ORM\OneToMany(targetEntity: Like::class, mappedBy:"thread", orphanRemoval:true, cascade:["persist"])]
    protected $likes;

    public function getLikes(): Collection
    {
        return $this->likes;
    }

    public function addLike(Like $like): self
    {
        // Check if user already likes
        $user = $like->getUser();
        foreach ($user->getLikes() as $_like) {
            if ($_like->getThread() != $this) {
                continue;
            }
            return $this;
        }

        // Attach new like !
        if (!$this->likes->contains($like)) {
            $this->likes[] = $like;
            $like->setThread($this);
        }
        return $this;
    }

    public function removeLike(?Like $like): self
    {
        $this->likes->removeElement($like);
        return $this;
    }

    public function isLiked(?User $user, ?string $icon = null /* Icon type: thumbs up, thumbs down,.. */): bool
    {
        if ($user == null) {
            return false;
        }

        foreach ($this->likes as $like) {
            if ($like->getUser() != $user) {
                continue;
            }
            if ($icon && $like->getIcon() != $icon) {
                continue;
            }
            return true;
        }

        return false;
    }

    #[ORM\Column(type:"datetime")]
    #[Timestamp(on:"create")]
    protected $createdAt;

    public function getCreatedAt(): ?DateTimeInterface
    {
        return $this->createdAt;
    }

    #[ORM\Column(type:"datetime")]
    #[Timestamp(on:["update", "create"])]
    protected $updatedAt;

    public function getUpdatedAt(): ?DateTimeInterface
    {
        return $this->updatedAt;
    }

    /** Has the thread written though none of its columns changed: the date is always later than the row's (see User::setPlainPassword()). */
    public function poke(): self
    {
        $now = new DateTime("now");
        if ($this->updatedAt && $this->updatedAt->getTimestamp() >= $now->getTimestamp()) {
            $now->setTimestamp($this->updatedAt->getTimestamp() + 1);
        }
        $this->updatedAt = $now;

        return $this;
    }

    #[ORM\Column(type:"datetime", nullable:true)]
    #[Versionable]
    protected $publishedAt;

    public function getPublishedAt(): ?DateTimeInterface
    {
        return $this->publishedAt;
    }

    public function getPublishTime(): ?int
    {
        return $this->publishedAt ? $this->publishedAt->getTimestamp() - time() : null;
    }

    public function getPublishTimeStr(): ?string
    {
        $publishTime = $this->getPublishTime();
        return $publishTime ? Duration::spell($publishTime, Runtime::translations()) : null;
    }

    public function setPublishedAt(?DateTimeInterface $publishedAt): self
    {
        $this->publishedAt = $publishedAt;
        return $this;
    }

    public function getKeywords(?string $locale = null, int $inheritanceDepthIfNotSet = 0): array
    {
        $keywords = $this->translate($locale)->getKeywords();
        if (!$keywords && $inheritanceDepthIfNotSet > 0) {
            $keywords = ($this->getParent() ? $this->getParent()->getKeywords($locale, --$inheritanceDepthIfNotSet) : null);
        }

        return $keywords ?? [];
    }

    /**
     * @param array $keywords
     * @param string|null $locale
     * @param int $inheritanceDepthIfNotSet
     * @return mixed
     * @throws \Exception
     */
    public function setKeywords(array $keywords, ?string $locale = null, int $inheritanceDepthIfNotSet = 0)
    {
        if ($inheritanceDepthIfNotSet > 0) {
            return $this->translate($locale)->setKeywords(empty($keywords) || $keywords === $this->getParent()->getKeywords($locale, --$inheritanceDepthIfNotSet) ? [] : $keywords);
        }

        return $this->translate($locale)->setKeywords($keywords);
    }

    public function getHeadline(?string $locale = null, int $inheritanceDepthIfNotSet = 0): ?string
    {
        $headline = $this->translate($locale)->getHeadline();
        if ($inheritanceDepthIfNotSet > 0) {
            $headline ??= ($this->getParent() ? $this->getParent()->getHeadline($locale, --$inheritanceDepthIfNotSet) : null);
        }

        return $headline;
    }

    /**
     * @param string|null $headline
     * @param string|null $locale
     * @param int $inheritanceDepthIfNotSet
     * @return mixed
     * @throws \Exception
     */
    public function setHeadline(?string $headline, ?string $locale = null, int $inheritanceDepthIfNotSet = 0)
    {
        if ($inheritanceDepthIfNotSet > 0) {
            return $this->translate($locale)->setHeadline(empty($headline) || $headline === $this->getParent()->getHeadline($locale, --$inheritanceDepthIfNotSet) ? null : $headline);
        }

        return $this->translate($locale)->setHeadline($headline);
    }

    public function getTitle(?string $locale = null, int $inheritanceDepthIfNotSet = 0): ?string
    {
        $title = $this->translate($locale)->getTitle();
        if ($inheritanceDepthIfNotSet > 0) {
            $title ??= ($this->getParent() ? $this->getParent()->getTitle($locale, --$inheritanceDepthIfNotSet) : null);
        }

        return $title;
    }

    /**
     * @param string|null $title
     * @param string|null $locale
     * @param int $inheritanceDepthIfNotSet
     * @return mixed
     * @throws \Exception
     */
    public function setTitle(?string $title, ?string $locale = null, int $inheritanceDepthIfNotSet = 0)
    {
        if ($inheritanceDepthIfNotSet > 0) {
            return $this->translate($locale)->setTitle(empty($title) || $title === $this->getParent()->getTitle($locale, --$inheritanceDepthIfNotSet) ? null : $title);
        }
        return $this->translate($locale)->setTitle($title);
    }

    public function getExcerpt(?string $locale = null, int $inheritanceDepthIfNotSet = 0): ?string
    {
        $excerpt = $this->translate($locale)->getExcerpt();
        if ($inheritanceDepthIfNotSet > 0) {
            $excerpt ??= ($this->getParent() ? $this->getParent()->getExcerpt($locale, --$inheritanceDepthIfNotSet) : null);
        }

        return $excerpt;
    }

    /**
     * @param string|null $excerpt
     * @param string|null $locale
     * @param int $inheritanceDepthIfNotSet
     * @return mixed
     * @throws \Exception
     */
    public function setExcerpt(?string $excerpt, ?string $locale = null, int $inheritanceDepthIfNotSet = 0)
    {
        if ($inheritanceDepthIfNotSet > 0) {
            return $this->translate($locale)->setExcerpt(empty($excerpt) || $excerpt === $this->getParent()->getExcerpt($locale, --$inheritanceDepthIfNotSet) ? null : $excerpt);
        }

        return $this->translate($locale)->setExcerpt($excerpt);
    }

    public function getContent(?string $locale = null, int $inheritanceDepthIfNotSet = 0): ?string
    {
        $content = $this->translate($locale)->getContent();
        if ($inheritanceDepthIfNotSet > 0) {
            $content ??= ($this->getParent() ? $this->getParent()->getContent($locale, --$inheritanceDepthIfNotSet) : null);
        }

        return $content;
    }

    /**
     * @param string|null $content
     * @param string|null $locale
     * @param int $inheritanceDepthIfNotSet
     * @return mixed
     * @throws \Exception
     */
    public function setContent(?string $content, ?string $locale = null, int $inheritanceDepthIfNotSet = 0)
    {
        if ($inheritanceDepthIfNotSet > 0) {
            return $this->translate($locale)->setContent(empty($content) || $content === $this->getParent()->getContent($locale, --$inheritanceDepthIfNotSet) ? null : $content);
        }

        return $this->translate($locale)->setContent($content);
    }
}
