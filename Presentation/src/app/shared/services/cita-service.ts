import { inject, Injectable, signal } from '@angular/core';
import { HttpClient, httpResource } from '@angular/common/http';
import { CitaCreateInput, CitaModel } from '../models/cita-model';
import { environment } from '../../../environments/environment';

type ParametrosCita = Record<string, string | number | boolean>;

const _SERVIDOR = environment.servidor;

interface RespuestaCitas {
  data: CitaModel[];
  pagination: {
    offset: number;
    limit: number;
    total: number;
  };
}

interface RespuestaMisCitas {
  data: CitaModel[];
}


@Injectable({ providedIn: 'root' })
export class CitaService {
  private readonly parametros = signal<ParametrosCita | null>(null);
  private readonly verMisCitas = signal(false);
  private readonly pagina = signal({ offset: 0, limit: 5 });
  private readonly http = inject(HttpClient);


  // Listado paginado con filtros (solo el Admin)
  readonly citas = httpResource<RespuestaCitas>(() => {
    const parametros = this.parametros();
    const { offset, limit } = this.pagina();
    if (parametros === null) {
      return undefined;
    }

    return {
      url:  `${_SERVIDOR}/citas/filter/${offset}/${limit}`,
      params: parametros,
    };
  });

  // Citas del usuario del token (el Médico y el Paciente)
  readonly misCitas = httpResource<RespuestaMisCitas>(() => {
    return this.verMisCitas() ? `${_SERVIDOR}/citas/mis-citas` : undefined;
  });  

  filtrar(parametros: ParametrosCita): void {
    // un filtro nuevo vuelve a la primera página (se conserva el tamaño de página)
    this.pagina.update((p) => ({ ...p, offset: 0 }));
    // ...parametros usando el operador spread para crear un nuevo objeto y evitar mutaciones
    this.parametros.set({ ...parametros });
  }

  paginar(offset: number, limit: number): void {
    this.pagina.set({ offset, limit });
  }

  buscarMisCitas(): void {
    this.verMisCitas.set(true);
  }

 guardar(datos: CitaCreateInput, id?: number) {
    if (id !== undefined) { //Modificando la cita
      return this.http.put<any>(`${_SERVIDOR}/citas/${id}`, datos);
    } else { //Nueva cita
      return this.http.post<any>(`${_SERVIDOR}/citas`, datos);
    }
  }

  cancelar(id: number) {
    return this.http.patch<any>(`${_SERVIDOR}/citas/cancel/${id}`, {});
  }

  cambiarEstado(id: number, estado: string) {
    return this.http.patch<any>(`${_SERVIDOR}/citas/estado/${id}`, { estado });
  }

  eliminar(id: number) {
    return this.http.delete<any>(`${_SERVIDOR}/citas/${id}`);
  }
}
