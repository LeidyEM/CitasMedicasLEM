import { Component, computed, effect, inject, OnInit, signal } from '@angular/core';
import { httpResource } from '@angular/common/http';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatTableModule } from '@angular/material/table';
import { MatDialogModule, MatDialog } from '@angular/material/dialog';
import { MatInputModule } from '@angular/material/input';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatExpansionModule } from '@angular/material/expansion';
import { form, FormField } from '@angular/forms/signals';
import { CitaService } from '../../shared/services/cita-service';
import { CitaCreateInput, CitaModel } from '../../shared/models/cita-model';
import { PacienteModel } from '../../shared/models/paciente-model';
import { MedicoModel } from '../../shared/models/medico-model';
import { FrmCita } from '../forms/frm-cita/frm-cita';
import { DialogoGeneral } from '../forms/dialogo-general/dialogo-general';
import { PrintService } from '../../shared/services/print.service';
import { AuthService } from '../../shared/services/auth.service';
import { Roles } from '../../shared/models/roles';
import { environment } from '../../../environments/environment';
type FilterForm = {
  estado: string;
  medico_id: string;
  paciente_id: string;
  fecha_desde: string;
  fecha_hasta: string;
};

@Component({
  imports: [MatCardModule, MatButtonModule, MatIconModule, MatTableModule, 
    MatDialogModule, MatExpansionModule, MatFormFieldModule, MatInputModule,
  FormField, MatPaginatorModule],
  selector: 'app-citas-component',
  styleUrl: './citas-component.css',
  templateUrl: './citas-component.html',
})
export class CitasComponent implements OnInit {
  // El rol del usuario define qué citas ve y qué acciones tiene
  private readonly srvAuth = inject(AuthService);
  readonly esAdmin = this.srvAuth.userActualS().rol_id === Roles.Admin;
  readonly esMedico = this.srvAuth.userActualS().rol_id === Roles.Medico;
  readonly esPaciente = this.srvAuth.userActualS().rol_id === Roles.Paciente;

  filtro : FilterForm = { estado: '', medico_id: '', paciente_id: '', fecha_desde: '', fecha_hasta: ''};
  // El Médico ve el paciente y el Paciente ve el médico de cada cita
  displayedColumns: string[] = this.esAdmin
    ? ['id', 'fecha_hora', 'paciente_nombre', 'medico_nombre', 'especialidad_nombre', 'estado', 'motivo', 'botonera']
    : this.esMedico
      ? ['id', 'fecha_hora', 'paciente_nombre', 'estado', 'motivo', 'botonera']
      : ['id', 'fecha_hora', 'medico_nombre', 'especialidad_nombre', 'estado', 'motivo', 'botonera'];
  dataSource = signal<CitaModel[]>([]);
  srvCita = inject(CitaService);
  private readonly srvPrint = inject(PrintService);
  dialog = inject(MatDialog);
  panelFilterState = signal(false);

  // Listas para los filtros de médico y paciente (solo el Admin)
  readonly pacientes = httpResource<{ data: PacienteModel[] }>(() => this.esAdmin ? `${environment.servidor}/pacientes` : undefined);
  readonly medicos = httpResource<{ data: MedicoModel[] }>(() => this.esAdmin ? `${environment.servidor}/medicos` : undefined);

  // Paginación
  readonly opcionesPagina = [5, 10, 20];
  pageIndex = signal(0);
  pageSize = signal(5);
  totalCitas = computed(() => this.srvCita.citas.value()?.pagination?.total ?? 0);

  objFilter = signal<FilterForm>({
    estado: '',
    medico_id: '',
    paciente_id: '',
    fecha_desde: '',
    fecha_hasta: ''
  });

  frmFilter = form(this.objFilter, (s) => {
    s.estado;
    s.medico_id;
    s.paciente_id;
    s.fecha_desde;
    s.fecha_hasta;
  }); 
  
  constructor() {
    effect(() => {
      if (this.esAdmin) {
        const respuesta = this.srvCita.citas.value();
        if (respuesta !== undefined) {
          this.dataSource.set(respuesta.data);
        }
      } else {
        const respuesta = this.srvCita.misCitas.value();
        if (respuesta !== undefined) {
          // mis-citas trae 'paciente', 'medico' y 'especialidad'
          // Se pasan a los nombres que usa la tabla
          this.dataSource.set(respuesta.data.map((cita) => ({
            ...cita,
            paciente_nombre: cita.paciente_nombre ?? cita.paciente,
            medico_nombre: cita.medico_nombre ?? cita.medico,
            especialidad_nombre: cita.especialidad_nombre ?? cita.especialidad,
          })));
        }
      }
    });
  }

  private resetearFiltro() {
    this.filtro = { estado: '', medico_id: '', paciente_id: '', fecha_desde: '', fecha_hasta: ''};
    this.filtrarCitas();
  }

  private filtrarCitas() {
    this.pageIndex.set(0); // el servicio también vuelve al offset 0
    this.srvCita.filtrar(this.filtro);
  }
  // Actualiza la tabla sin recargar la página (CA-7)
  recargar() {
    if (this.esAdmin) {
      this.srvCita.citas.reload();
    } else {
      this.srvCita.misCitas.reload();
    }
  }

  onPage(evento: PageEvent) {
    this.pageIndex.set(evento.pageIndex);
    this.pageSize.set(evento.pageSize);
    this.srvCita.paginar(evento.pageIndex * evento.pageSize, evento.pageSize);
  }

  private alertar(icono: string, mensaje: string, textoAceptar: string) {
    this.dialog.open(DialogoGeneral, {
      width: '30vw',
      maxWidth: '20rem',
      data: {
        icono: icono,
        texto: mensaje,
        textoAceptar: textoAceptar
      }
    });
  }

  // Muestra el estado Completada como "Atendida"
  etiquetaEstado(estado?: string): string {
    return estado === 'Completada' ? 'Atendida' : (estado ?? '');
  }
  
  public mostrarDialogo(titulo: string, datos?: CitaModel, id?: number) {
    const dialogRef = this.dialog.open<FrmCita, unknown, CitaCreateInput | false | undefined>(FrmCita, {
      width: '50vw',
      maxWidth: '35rem',
      data: {
        title: titulo,
        data: datos
      },
      disableClose : true
    });
    dialogRef.afterClosed().subscribe((citaCreada) => {
      if (citaCreada === undefined || citaCreada === false) {
        return;
      }

      this.srvCita.guardar(citaCreada, id).subscribe({
        complete: () => {
          this.recargar();
          this.alertar('check', id === undefined ? 'Cita creada' : 'Cita actualizada', ' Aceptar ');
        },
        error: (error) => {
          // muestra el mensaje del backend (ejemplo: el médico o el paciente ya tiene una cita en ese horario)
          this.alertar('error', this.mensajeError(error, 'No se pudo guardar la cita'), ' Aceptar ');
        },
      });
    });
  } //Fin de mostrarDialogo 
  
  // Toma el mensaje que devuelve el backend = 'error' (409, 403, 404) o el primero de 'errors' (422)
  mensajeError(error: any, mensajePorDefecto: string): string {
    const errores = error.error?.errors;
    return error.error?.error ?? (errores ? Object.values(errores)[0] as string : mensajePorDefecto);
  }

  onCreate() {
    this.mostrarDialogo('Nueva Cita');
  }

  onEdit(cita: CitaModel) {
    this.mostrarDialogo('Editar Cita', cita, cita.id);
  }

  // Este pide la confirmación con un dialogo-general y ejecuta la acción
  // La tabla se actualiza sin recargar (CA-7)
  private confirmarAccion(mensaje: string, textoAceptar: string, accion: () => any, mensajeExito: string, mensajeFallo: string) {
    const dialogRef = this.dialog.open(DialogoGeneral, {
      width: '30vw',
      maxWidth: '20rem',
      data: {
        icono: 'warning',
        texto: mensaje,
        textoAceptar: textoAceptar,
        textoCancelar: ' Volver '
      }
    });
    dialogRef.afterClosed().subscribe((confirmado) => {
      if (confirmado !== true) {
        return;
      }

      accion().subscribe({
        complete: () => {
          this.recargar();
          this.alertar('check', mensajeExito, ' Aceptar ');
        },
        error: (error: any) => {
          this.alertar('error', this.mensajeError(error, mensajeFallo), ' Aceptar ');
        },
      });
    });
  }

  // RF-02, el Admin o el Paciente dueño cancela una cita Programada
  onCancel(cita: CitaModel) {
    this.confirmarAccion('¿Desea cancelar la cita?', ' Cancelar cita ',
      () => this.srvCita.cancelar(cita.id!), 'Cita cancelada', 'No se pudo cancelar la cita');
  }  

  // CA-3, el Admin o el Médico dueño marca la cita como atendida (o sea Completada)
  onCompletar(cita: CitaModel) {
    this.confirmarAccion('¿Desea marcar la cita como atendida?', ' Marcar atendida ',
      () => this.srvCita.cambiarEstado(cita.id!, 'Completada'), 'Cita marcada como atendida', 'No se pudo cambiar el estado de la cita');
  }

  // RN-07, el Admin solo elimina citas Canceladas
  onDelete(cita: CitaModel) {
    this.confirmarAccion('¿Desea eliminar la cita? Esta acción no se puede deshacer.', ' Eliminar ',
      () => this.srvCita.eliminar(cita.id!), 'Cita eliminada', 'No se pudo eliminar la cita');
  }

  onPrint(): void {
    const columnas = ['Id', 'Fecha y hora', 'Paciente', 'Médico', 'Estado', 'Motivo'];
    const filas = this.dataSource().map((fila) => [
      fila.id?.toString() ?? '',
      fila.fecha_hora,
      fila.paciente_nombre ?? '',
      fila.medico_nombre ?? '',
      this.etiquetaEstado(fila.estado),
      fila.motivo ?? ''
    ]);
    this.srvPrint.print(columnas, filas, 'Listado de citas');
  }
  
  onFilterClose() {
    this.objFilter.set({ estado: '', medico_id: '', paciente_id: '', fecha_desde: '', fecha_hasta: '' });
    this.resetearFiltro();
    this.panelFilterState.set(false);
  }

  toggleFilterPanel(): void {
    this.panelFilterState.update((isOpen) => !isOpen);
  }

  onFilterChange() {
    this.filtro = { ...this.objFilter() };
    this.filtrarCitas();
  }

  ngOnInit(): void {
    if (this.esAdmin) {
      this.resetearFiltro();
    } else {
      this.srvCita.buscarMisCitas();
      this.srvCita.misCitas.reload(); // Datos frescos cada vez que se entra a la pantalla
    }
  }
}