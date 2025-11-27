# Guide Frontend - Affichage des données de démonstration

## 📋 Vue d'ensemble

Ce guide explique comment afficher les données de démo créées via `php bin/console app:create-demo-data` dans l'interface frontend.

---

## 1️⃣ Affichage des patients avec statuts spéciaux

### Endpoint
`GET /api/formateur/patients`

### Types TypeScript

```typescript
export interface Patient {
  id: string;
  nom: string;
  prenom: string;
  genre: 'Mr' | 'Mme' | 'Mlle' | 'Enfant';
  dateNaissance: string; // "YYYY-MM-DD"
  numeroSecu: string | null;
  email: string | null;
  telephone: string | null;
  ville: string;
  codePostal: string;
  dossierComplet?: boolean;
  justificatifsManquants?: string[];
  isMineur?: boolean; // à calculer côté front
  numeroSecuValide?: boolean; // à vérifier côté front
}

export interface PatientsResponse {
  data: Patient[];
  total: number;
  page: number;
  limit: number;
}
```

### Composant React - Liste des patients avec badges

```tsx
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';

// Hook pour récupérer les patients
function useFormateurPatients(filters?: { search?: string; page?: number }) {
  return useQuery({
    queryKey: ['formateur-patients', filters],
    queryFn: async () => {
      const params = new URLSearchParams();
      if (filters?.search) params.append('search', filters.search);
      if (filters?.page) params.append('page', filters.page.toString());
      
      const res = await axios.get(`/api/formateur/patients?${params}`);
      return res.data as PatientsResponse;
    },
  });
}

// Fonction utilitaire pour vérifier si mineur
function isMineur(dateNaissance: string): boolean {
  const birthDate = new Date(dateNaissance);
  const today = new Date();
  const age = today.getFullYear() - birthDate.getFullYear();
  const monthDiff = today.getMonth() - birthDate.getMonth();
  if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
    return age - 1 < 18;
  }
  return age < 18;
}

// Fonction utilitaire pour valider numéro de sécu
function isNumeroSecuValide(numeroSecu: string | null): boolean {
  if (!numeroSecu) return false;
  // Format: 1 85 12 75 123 456 78
  // Département doit être entre 01 et 95 (hors 20, 96-99)
  const cleaned = numeroSecu.replace(/\s/g, '');
  if (cleaned.length !== 15) return false;
  const dept = parseInt(cleaned.substring(3, 5));
  return dept >= 1 && dept <= 95 && dept !== 20;
}

// Composant principal
function PatientsList() {
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  
  const { data, isLoading, error } = useFormateurPatients({ search, page });

  if (isLoading) return <div>Chargement...</div>;
  if (error) return <div>Erreur lors du chargement</div>;

  return (
    <div>
      <h2>Liste des patients</h2>
      
      <input
        type="text"
        placeholder="Rechercher un patient..."
        value={search}
        onChange={(e) => setSearch(e.target.value)}
      />

      <table>
        <thead>
          <tr>
            <th>Nom</th>
            <th>Prénom</th>
            <th>Date de naissance</th>
            <th>Statut</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          {data?.data.map((patient) => {
            const mineur = isMineur(patient.dateNaissance);
            const secuValide = isNumeroSecuValide(patient.numeroSecu);
            const dossierComplet = patient.dossierComplet ?? true;
            
            return (
              <tr key={patient.id}>
                <td>{patient.nom}</td>
                <td>{patient.prenom}</td>
                <td>
                  {new Date(patient.dateNaissance).toLocaleDateString('fr-FR')}
                  {mineur && <span className="badge badge-warning">Mineur</span>}
                </td>
                <td>
                  <div className="badges">
                    {!dossierComplet && (
                      <span className="badge badge-danger" title={patient.justificatifsManquants?.join(', ')}>
                        ⚠️ Dossier incomplet
                      </span>
                    )}
                    {!secuValide && patient.numeroSecu && (
                      <span className="badge badge-warning">
                        ⚠️ Sécu invalide
                      </span>
                    )}
                    {mineur && (
                      <span className="badge badge-info">
                        👶 Mineur
                      </span>
                    )}
                    {dossierComplet && secuValide && !mineur && (
                      <span className="badge badge-success">✓ OK</span>
                    )}
                  </div>
                </td>
                <td>
                  <button onClick={() => navigate(`/patients/${patient.id}`)}>
                    Voir détails
                  </button>
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>

      {/* Pagination */}
      {data && (
        <div className="pagination">
          <button 
            disabled={page === 1} 
            onClick={() => setPage(p => p - 1)}
          >
            Précédent
          </button>
          <span>Page {page} / {Math.ceil(data.total / data.limit)}</span>
          <button 
            disabled={page >= Math.ceil(data.total / data.limit)} 
            onClick={() => setPage(p => p + 1)}
          >
            Suivant
          </button>
        </div>
      )}
    </div>
  );
}
```

### Styles CSS pour les badges

```css
.badges {
  display: flex;
  gap: 0.5rem;
  flex-wrap: wrap;
}

.badge {
  padding: 0.25rem 0.5rem;
  border-radius: 0.25rem;
  font-size: 0.75rem;
  font-weight: 500;
}

.badge-danger {
  background-color: #fee;
  color: #c33;
  border: 1px solid #fcc;
}

.badge-warning {
  background-color: #ffd;
  color: #c90;
  border: 1px solid #fdc;
}

.badge-info {
  background-color: #eef;
  color: #369;
  border: 1px solid #cdf;
}

.badge-success {
  background-color: #efe;
  color: #3a6;
  border: 1px solid #cfc;
}
```

---

## 2️⃣ Affichage des rendez-vous

### Endpoint
`GET /api/rendez-vous` (ou endpoint spécifique formateur)

### Composant React

```tsx
function useRendezVous(filters?: { dateFrom?: string; dateTo?: string }) {
  return useQuery({
    queryKey: ['rendez-vous', filters],
    queryFn: async () => {
      const params = new URLSearchParams();
      if (filters?.dateFrom) params.append('date_from', filters.dateFrom);
      if (filters?.dateTo) params.append('date_to', filters.dateTo);
      
      const res = await axios.get(`/api/rendez-vous?${params}`);
      return res.data as { data: RendezVous[] };
    },
  });
}

interface RendezVous {
  id: string;
  patient: { nom: string; prenom: string };
  startAt: string; // ISO datetime
  endAt: string;
  motif: string;
  statut: 'PLANIFIE' | 'CONFIRME' | 'ANNULE' | 'TERMINE';
  lieu: string;
}

function RendezVousList() {
  const { data, isLoading } = useRendezVous({
    dateFrom: new Date().toISOString().split('T')[0],
    dateTo: new Date(Date.now() + 7 * 24 * 60 * 60 * 1000).toISOString().split('T')[0],
  });

  if (isLoading) return <div>Chargement...</div>;

  return (
    <div>
      <h2>Rendez-vous à venir</h2>
      <div className="rdv-list">
        {data?.data.map((rdv) => (
          <div key={rdv.id} className="rdv-card">
            <div className="rdv-time">
              {new Date(rdv.startAt).toLocaleTimeString('fr-FR', { 
                hour: '2-digit', 
                minute: '2-digit' 
              })}
            </div>
            <div className="rdv-info">
              <strong>{rdv.patient.prenom} {rdv.patient.nom}</strong>
              <p>{rdv.motif}</p>
              <span className={`statut statut-${rdv.statut.toLowerCase()}`}>
                {rdv.statut}
              </span>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
```

---

## 3️⃣ Affichage des hospitalisations avec pré-admission

### Endpoint
`GET /api/hospitalisations` (ou endpoint spécifique)

### Composant React

```tsx
interface Hospitalisation {
  id: string;
  patient: { nom: string; prenom: string };
  dateAdmission: string; // "YYYY-MM-DD"
  dateSortie: string | null; // null = pré-admission
  motifAdmission: string;
  service: string;
  medecin?: { nom: string; prenom: string };
}

function HospitalisationsList() {
  const { data, isLoading } = useQuery({
    queryKey: ['hospitalisations'],
    queryFn: async () => {
      const res = await axios.get('/api/hospitalisations');
      return res.data as { data: Hospitalisation[] };
    },
  });

  if (isLoading) return <div>Chargement...</div>;

  return (
    <div>
      <h2>Hospitalisations</h2>
      <table>
        <thead>
          <tr>
            <th>Patient</th>
            <th>Date admission</th>
            <th>Date sortie</th>
            <th>Service</th>
            <th>Statut</th>
          </tr>
        </thead>
        <tbody>
          {data?.data.map((hosp) => {
            const isPreAdmission = hosp.dateSortie === null;
            
            return (
              <tr key={hosp.id}>
                <td>{hosp.patient.prenom} {hosp.patient.nom}</td>
                <td>{new Date(hosp.dateAdmission).toLocaleDateString('fr-FR')}</td>
                <td>
                  {hosp.dateSortie 
                    ? new Date(hosp.dateSortie).toLocaleDateString('fr-FR')
                    : <span className="badge badge-warning">Pré-admission</span>
                  }
                </td>
                <td>{hosp.service}</td>
                <td>
                  {isPreAdmission ? (
                    <span className="badge badge-info">⏳ Pré-admission</span>
                  ) : (
                    <span className="badge badge-success">✓ Admis</span>
                  )}
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}
```

---

## 4️⃣ Affichage des documents manquants

### Endpoint
`GET /api/justificatifs/patients-incomplets`

### Composant React

```tsx
interface PatientIncomplet {
  id: string;
  nom: string;
  prenom: string;
  justificatifsManquants: string[];
  totalManquants: number;
}

function DocumentsManquants() {
  const { data, isLoading } = useQuery({
    queryKey: ['patients-incomplets'],
    queryFn: async () => {
      const res = await axios.get('/api/justificatifs/patients-incomplets');
      return res.data as { data: PatientIncomplet[]; total: number };
    },
  });

  if (isLoading) return <div>Chargement...</div>;

  return (
    <div>
      <h2>Patients avec documents manquants ({data?.total ?? 0})</h2>
      <div className="patients-incomplets">
        {data?.data.map((patient) => (
          <div key={patient.id} className="patient-card">
            <h3>{patient.prenom} {patient.nom}</h3>
            <p className="count">⚠️ {patient.totalManquants} document(s) manquant(s)</p>
            <ul>
              {patient.justificatifsManquants.map((doc, idx) => (
                <li key={idx} className="doc-manquant">
                  ❌ {doc}
                </li>
              ))}
            </ul>
          </div>
        ))}
      </div>
    </div>
  );
}
```

---

## 5️⃣ Affichage de l'agenda médecin rempli

### Endpoint
`GET /api/rendez-vous?medecin_id={id}&date_from={date}&date_to={date}`

### Composant React - Vue calendrier/semaine

```tsx
function AgendaMedecin({ medecinId }: { medecinId: string }) {
  const [semaine, setSemaine] = useState(new Date());
  
  const dateFrom = new Date(semaine);
  dateFrom.setDate(dateFrom.getDate() - dateFrom.getDay() + 1); // Lundi
  const dateTo = new Date(dateFrom);
  dateTo.setDate(dateTo.getDate() + 4); // Vendredi

  const { data, isLoading } = useQuery({
    queryKey: ['agenda-medecin', medecinId, dateFrom.toISOString()],
    queryFn: async () => {
      const params = new URLSearchParams({
        medecin_id: medecinId,
        date_from: dateFrom.toISOString().split('T')[0],
        date_to: dateTo.toISOString().split('T')[0],
      });
      const res = await axios.get(`/api/rendez-vous?${params}`);
      return res.data as { data: RendezVous[] };
    },
  });

  // Grouper les RDV par jour
  const rdvParJour = useMemo(() => {
    const grouped: Record<string, RendezVous[]> = {};
    data?.data.forEach((rdv) => {
      const jour = new Date(rdv.startAt).toISOString().split('T')[0];
      if (!grouped[jour]) grouped[jour] = [];
      grouped[jour].push(rdv);
    });
    return grouped;
  }, [data]);

  const joursSemaine = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi'];
  const heures = Array.from({ length: 8 }, (_, i) => 9 + i * 0.5); // 9h à 16h30

  if (isLoading) return <div>Chargement...</div>;

  return (
    <div>
      <div className="agenda-header">
        <button onClick={() => setSemaine(d => new Date(d.setDate(d.getDate() - 7)))}>
          ← Semaine précédente
        </button>
        <h2>
          Semaine du {dateFrom.toLocaleDateString('fr-FR')} au {dateTo.toLocaleDateString('fr-FR')}
        </h2>
        <button onClick={() => setSemaine(d => new Date(d.setDate(d.getDate() + 7)))}>
          Semaine suivante →
        </button>
      </div>

      <div className="agenda-table">
        <table>
          <thead>
            <tr>
              <th>Heure</th>
              {joursSemaine.map((jour, idx) => {
                const date = new Date(dateFrom);
                date.setDate(date.getDate() + idx);
                return (
                  <th key={jour}>
                    {jour}<br />
                    <small>{date.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })}</small>
                  </th>
                );
              })}
            </tr>
          </thead>
          <tbody>
            {heures.map((heure) => {
              const heureStr = `${Math.floor(heure)}:${heure % 1 === 0 ? '00' : '30'}`;
              return (
                <tr key={heure}>
                  <td className="heure">{heureStr}</td>
                  {joursSemaine.map((_, jourIdx) => {
                    const date = new Date(dateFrom);
                    date.setDate(date.getDate() + jourIdx);
                    const jourKey = date.toISOString().split('T')[0];
                    const rdvDuJour = rdvParJour[jourKey]?.filter(rdv => {
                      const rdvHeure = new Date(rdv.startAt);
                      return rdvHeure.getHours() === Math.floor(heure) && 
                             rdvHeure.getMinutes() === (heure % 1 === 0 ? 0 : 30);
                    }) || [];

                    return (
                      <td key={jourIdx} className="cellule-agenda">
                        {rdvDuJour.map((rdv) => (
                          <div key={rdv.id} className="rdv-cellule">
                            <strong>{rdv.patient.prenom} {rdv.patient.nom}</strong>
                            <small>{rdv.motif}</small>
                          </div>
                        ))}
                      </td>
                    );
                  })}
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>

      <div className="agenda-stats">
        <p>
          <strong>{data?.data.length ?? 0}</strong> rendez-vous cette semaine
        </p>
      </div>
    </div>
  );
}
```

### Styles CSS pour l'agenda

```css
.agenda-table {
  overflow-x: auto;
}

.agenda-table table {
  width: 100%;
  border-collapse: collapse;
}

.agenda-table th {
  background-color: #f5f5f5;
  padding: 0.5rem;
  text-align: center;
  border: 1px solid #ddd;
}

.agenda-table td {
  border: 1px solid #ddd;
  padding: 0.25rem;
  vertical-align: top;
  min-width: 150px;
  height: 60px;
}

.agenda-table .heure {
  background-color: #f9f9f9;
  font-weight: bold;
  text-align: right;
  padding-right: 1rem;
}

.rdv-cellule {
  background-color: #e3f2fd;
  border-left: 3px solid #2196f3;
  padding: 0.25rem;
  margin-bottom: 0.25rem;
  font-size: 0.875rem;
}

.rdv-cellule strong {
  display: block;
  font-size: 0.75rem;
}

.rdv-cellule small {
  display: block;
  color: #666;
  font-size: 0.7rem;
}
```

---

## 6️⃣ Vue d'ensemble - Dashboard formateur

### Composant React - Dashboard complet

```tsx
function FormateurDashboard() {
  return (
    <div className="dashboard">
      <h1>Tableau de bord Formateur</h1>
      
      <div className="dashboard-grid">
        {/* Stats rapides */}
        <div className="stat-card">
          <h3>Patients</h3>
          <PatientsStats />
        </div>

        <div className="stat-card">
          <h3>Rendez-vous cette semaine</h3>
          <RendezVousStats />
        </div>

        <div className="stat-card">
          <h3>Dossiers incomplets</h3>
          <DocumentsManquantsStats />
        </div>
      </div>

      {/* Sections détaillées */}
      <section>
        <h2>Patients avec statuts spéciaux</h2>
        <PatientsList />
      </section>

      <section>
        <h2>Agenda médecin</h2>
        <AgendaMedecin medecinId="uuid-medecin" />
      </section>

      <section>
        <h2>Hospitalisations</h2>
        <HospitalisationsList />
      </section>
    </div>
  );
}
```

---

## 📝 Notes importantes

1. **Calculs côté frontend** : Certains calculs (mineur, sécu valide) peuvent être faits côté frontend pour éviter des appels API supplémentaires.

2. **Badges visuels** : Utilise des badges colorés pour identifier rapidement les statuts spéciaux (dossier incomplet, sécu invalide, mineur, pré-admission).

3. **Filtres** : Ajoute des filtres pour afficher uniquement :
   - Les patients avec dossier incomplet
   - Les patients mineurs
   - Les rendez-vous d'une semaine spécifique
   - Les hospitalisations en pré-admission

4. **Performance** : Pour l'agenda rempli, considère la pagination ou le chargement progressif si il y a beaucoup de rendez-vous.



