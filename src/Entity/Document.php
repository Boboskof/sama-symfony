<?php

namespace App\Entity;

use App\Enum\TypeDocument;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;
use Vich\UploaderBundle\Mapping\Annotation as Vich;
use ApiPlatform\Metadata\ApiResource;

/**
 * Entité Document - Représentation des documents médicaux
 * 
 * Cette entité gère le stockage et la métadonnées des documents médicaux
 * uploadés via VichUploaderBundle. Elle permet de lier différemment types
 * de documents (ordonnances, radiographies, comptes-rendus, etc.) aux patients.
 * 
 * Fonctionnalités principales :
 * - Upload et stockage de fichiers avec VichUploaderBundle
 * - Organisation par patient et type de document
 * - Système d'archivage pour la gestion documentaire
 * - Métadonnées complètes (taille, type MIME, date d'upload)
 * - Tags pour catégorisation avancée
 * 
 * @author Borys web5
 * @version 1.0
 * 
 * @ORM\Entity
 * @ORM\Table(
 *     name="documents",
 *     indexes={
 *         @ORM\Index(name="idx_doc_patient_type", columns={"patient_id", "type"})
 *     }
 * )
 * @Vich\Uploadable
 */
#[ORM\Entity]
#[ORM\Table(name:'documents', indexes:[
    new ORM\Index(name:'idx_doc_patient_type', columns:['patient_id','type'])
])]
#[Vich\Uploadable]
#[ApiResource()]
class Document
{
    /** @var Uuid|null Identifiant unique du document (UUID généré automatiquement) */
    #[ORM\Id]
    #[ORM\Column(type:'uuid', unique:true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?Uuid $id = null;

    /** @var Patient Patient propriétaire du document (relation ManyToOne) */
    #[ORM\ManyToOne(targetEntity: Patient::class, inversedBy: 'documents')]
    #[ORM\JoinColumn(nullable:false)]
    private Patient $patient;

    /** @var User|null Utilisateur qui a uploadé le document (relation ManyToOne, nullable) */
    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'documents')]
    private ?User $uploadedBy = null;

    /** @var TypeDocument Type de document médical (enum) */
    #[ORM\Column(type:'string', enumType: TypeDocument::class)]
    private TypeDocument $type = TypeDocument::AUTRE;

    // ===== CHAMPS POUR VICHUPLOADERBUNDLE =====

    /** 
     * @var File|null Fichier physique uploadé (non mappé en base)
     * Annotation VichUploaderBundle pour la gestion des uploads
     */
    #[Vich\UploadableField(mapping: 'documents', fileNameProperty: 'fileName', size: 'size', mimeType: 'mimeType')]
    private ?File $file = null;

    /** @var string|null Nom du fichier stocké (généré automatiquement) */
    #[ORM\Column(length:255)]
    private ?string $fileName = null;

    /** @var string|null Type MIME du fichier (détecté automatiquement) */
    #[ORM\Column(length:100)]
    private ?string $mimeType = null;

    /** @var int|null Taille du fichier en octets */
    #[ORM\Column(type:'integer')]
    private ?int $size = null;

    /** @var string|null Nom original du fichier uploadé */
    #[ORM\Column(length:255)]
    private ?string $originalName = null;

    // ===== MÉTADONNÉES ET GESTION =====

    /** @var \DateTimeImmutable Date et heure d'upload du document */
    #[ORM\Column(type:'datetime_immutable')]
    private \DateTimeImmutable $uploadedAt;

    /** @var \DateTimeInterface|null Date d'archivage du document (null si non archivé) */
    #[ORM\Column(type:'datetime', nullable:true)]
    private ?\DateTimeInterface $archivedAt = null;

    /** @var array|null Tags pour catégoriser le document (stocké en JSON) */
    #[ORM\Column(type:'json', nullable:true)]
    private ?array $tags = null;

    /** @var \DateTimeInterface|null Date de dernière modification (gérée par VichUploaderBundle) */
    #[ORM\Column(type:'datetime', nullable:true)]
    private ?\DateTimeInterface $updatedAt = null;

    /**
     * Constructeur de l'entité Document
     * 
     * Initialise automatiquement la date d'upload à la création du document.
     */
    public function __construct(){ 
        $this->uploadedAt = new \DateTimeImmutable(); 
    }

    // ===== GETTERS ET SETTERS =====

    /**
     * Récupère l'identifiant unique du document
     * 
     * @return Uuid|null UUID du document
     */
    public function getId(): ?Uuid { 
        return $this->id; 
    }

    /**
     * Récupère le patient propriétaire du document
     * 
     * @return Patient Patient associé au document
     */
    public function getPatient(): Patient { 
        return $this->patient; 
    }

    /**
     * Définit le patient propriétaire du document
     * 
     * @param Patient $patient Patient à associer
     * @return self Instance courante pour le chaînage
     */
    public function setPatient(Patient $patient): self { 
        $this->patient = $patient; 
        return $this; 
    }

    /**
     * Récupère l'utilisateur qui a uploadé le document
     * 
     * @return User|null Utilisateur qui a uploadé le document
     */
    public function getUploadedBy(): ?User { 
        return $this->uploadedBy; 
    }

    /**
     * Définit l'utilisateur qui a uploadé le document
     * 
     * @param User|null $uploadedBy Utilisateur qui a uploadé le document
     * @return self Instance courante pour le chaînage
     */
    public function setUploadedBy(?User $uploadedBy): self { 
        $this->uploadedBy = $uploadedBy; 
        return $this; 
    }

    /**
     * Récupère le type de document médical
     * 
     * @return TypeDocument Type de document
     */
    public function getType(): TypeDocument { 
        return $this->type; 
    }

    /**
     * Définit le type de document médical
     * 
     * @param TypeDocument $type Type de document
     * @return self Instance courante pour le chaînage
     */
    public function setType(TypeDocument $type): self { 
        $this->type = $type; 
        return $this; 
    }

    /**
     * Récupère le fichier physique uploadé
     * 
     * @return File|null Fichier uploadé
     */
    public function getFile(): ?File { 
        return $this->file; 
    }

    /**
     * Définit le fichier physique uploadé
     * 
     * Cette méthode est appelée par VichUploaderBundle lors de l'upload.
     * Elle met automatiquement à jour la date de modification et le nom original.
     * 
     * @param File|null $file Fichier à associer
     * @return self Instance courante pour le chaînage
     */
    public function setFile(?File $file = null): self 
    { 
        $this->file = $file;
        if ($file) {
            // Mettre à jour la date de modification (déclenche l'upload par VichUploaderBundle)
            $this->updatedAt = new \DateTime();
            // Conserver le nom original si pas déjà défini
            if (!$this->originalName) {
                if ($file instanceof UploadedFile) {
                    $this->originalName = $file->getClientOriginalName();
                } else {
                    // Fallback pour les fichiers non uploadés (File simple)
                    $this->originalName = $file->getFilename();
                }
            }
        }
        return $this; 
    }

    /**
     * Récupère le nom du fichier stocké
     * 
     * @return string|null Nom du fichier généré automatiquement
     */
    public function getFileName(): ?string { 
        return $this->fileName; 
    }

    /**
     * Définit le nom du fichier stocké
     * 
     * @param string|null $fileName Nom du fichier généré automatiquement
     * @return self Instance courante pour le chaînage
     */
    public function setFileName(?string $fileName): self { 
        $this->fileName = $fileName; 
        return $this; 
    }

    /**
     * Récupère le nom original du fichier uploadé
     * 
     * @return string|null Nom original du fichier
     */
    public function getOriginalName(): ?string { 
        return $this->originalName; 
    }

    /**
     * Définit le nom original du fichier uploadé
     * 
     * @param string|null $originalName Nom original du fichier
     * @return self Instance courante pour le chaînage
     */
    public function setOriginalName(?string $originalName): self { 
        $this->originalName = $originalName; 
        return $this; 
    }

    /**
     * Récupère le type MIME du fichier
     * 
     * @return string|null Type MIME du fichier
     */
    public function getMimeType(): ?string { 
        return $this->mimeType; 
    }

    /**
     * Définit le type MIME du fichier
     * 
     * @param string|null $mimeType Type MIME du fichier
     * @return self Instance courante pour le chaînage
     */
    public function setMimeType(?string $mimeType): self { 
        $this->mimeType = $mimeType; 
        return $this; 
    }

    /**
     * Récupère la taille du fichier en octets
     * 
     * @return int|null Taille du fichier en octets
     */
    public function getSize(): ?int { 
        return $this->size; 
    }

    /**
     * Définit la taille du fichier en octets
     * 
     * @param int|null $size Taille du fichier en octets
     * @return self Instance courante pour le chaînage
     */
    public function setSize(?int $size): self { 
        $this->size = $size; 
        return $this; 
    }

    /**
     * Récupère la date d'upload du document
     * 
     * @return \DateTimeImmutable Date d'upload
     */
    public function getUploadedAt(): \DateTimeImmutable { 
        return $this->uploadedAt; 
    }

    /**
     * Définit la date d'upload du document
     * 
     * @param \DateTimeImmutable $uploadedAt Date d'upload
     * @return self Instance courante pour le chaînage
     */
    public function setUploadedAt(\DateTimeImmutable $uploadedAt): self { 
        $this->uploadedAt = $uploadedAt; 
        return $this; 
    }

    /**
     * Récupère la date d'archivage du document
     * 
     * @return \DateTimeInterface|null Date d'archivage (null si non archivé)
     */
    public function getArchivedAt(): ?\DateTimeInterface { 
        return $this->archivedAt; 
    }

    /**
     * Définit la date d'archivage du document
     * 
     * @param \DateTimeInterface|null $archivedAt Date d'archivage (null pour désarchiver)
     * @return self Instance courante pour le chaînage
     */
    public function setArchivedAt(?\DateTimeInterface $archivedAt): self { 
        $this->archivedAt = $archivedAt; 
        return $this; 
    }

    /**
     * Récupère les tags associés au document
     * 
     * @return array|null Tags du document (stockés en JSON)
     */
    public function getTags(): ?array { 
        return $this->tags; 
    }

    /**
     * Définit les tags associés au document
     * 
     * @param array|null $tags Tags du document (stockés en JSON)
     * @return self Instance courante pour le chaînage
     */
    public function setTags(?array $tags): self { 
        $this->tags = $tags; 
        return $this; 
    }

    /**
     * Récupère la date de dernière modification
     * 
     * @return \DateTimeInterface|null Date de dernière modification
     */
    public function getUpdatedAt(): ?\DateTimeInterface { 
        return $this->updatedAt; 
    }

    /**
     * Définit la date de dernière modification
     * 
     * @param \DateTimeInterface|null $updatedAt Date de dernière modification
     * @return self Instance courante pour le chaînage
     */
    public function setUpdatedAt(?\DateTimeInterface $updatedAt): self { 
        $this->updatedAt = $updatedAt; 
        return $this; 
    }
}
