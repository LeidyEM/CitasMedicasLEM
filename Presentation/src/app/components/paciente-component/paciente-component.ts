import { Component, computed, effect, inject, OnInit, signal } from '@angular/core';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatTableModule } from '@angular/material/table';
import { PacienteService } from '../../shared/services/paciente-service';
import { PacienteCreateInput, PacienteModel } from '../../shared/models/paciente-model';
import { FrmPaciente } from '../forms/frm-paciente/frm-paciente';
import { MatDialogModule, MatDialog } from '@angular/material/dialog';
import { DialogoGeneral } from '../forms/dialogo-general/dialogo-general';
import { PrintService } from '../../shared/services/print.service';
import { MatInputModule } from '@angular/material/input';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatExpansionModule } from '@angular/material/expansion';
import { form, FormField } from '@angular/forms/signals';
import { AuthService } from '../../shared/services/auth.service';

type FilterForm = {
  nombre: string;
  cedula: string;
};
@Component({
  imports: [MatCardModule, MatButtonModule, MatIconModule, MatTableModule, 
    MatDialogModule, MatExpansionModule, MatFormFieldModule, MatInputModule,
  FormField, MatPaginatorModule],
  selector: 'app-paciente-component',
  styleUrl: './paciente-component.css',
  templateUrl: './paciente-component.html',
})
export class PacienteComponent implements OnInit {
  buscarID = signal<number | null>(null);
  filtro : { nombre: string; cedula: string } = { nombre: '', cedula: ''};
  displayedColumns: string[] = [
    'id',
    'cedula',
    'nombre_completo',
    'fecha_nacimiento',
    'telefono',
    'botonera'
  ];
  dataSource = signal<PacienteModel[]>([]);
  srvPaciente = inject(PacienteService);
  private readonly srvPrint = inject(PrintService);
  dialog = inject(MatDialog);
  private readonly srvAuth = inject(AuthService);  
  panelFilterState = signal(false);

  // Paginación
  readonly opcionesPagina = [5, 10, 20];
  pageIndex = signal(0);
  pageSize = signal(5);
  totalPacientes = computed(() => this.srvPaciente.pacientes.value()?.pagination?.total ?? 0);

  objFilter = signal<FilterForm>({
    nombre : '',
    cedula : ''
  });

  frmFilter = form(this.objFilter, (s) => {
    s.nombre;
    s.cedula;
  });  


  constructor() {
    effect(() => {
      const respuesta = this.srvPaciente.pacientes.value();
      if (respuesta !== undefined) {
        this.dataSource.set(respuesta.data);
      }

    });

    effect(() => {
      const id = this.buscarID();
      const respuesta = this.srvPaciente.pacientePorId;

      if (id === null) {
        return;
      }

      if (respuesta.status() === 'resolved') {
        const paciente = respuesta.value()?.data;


        this.mostrarDialogo('Editar Paciente', paciente!, false, id);
      } else if (respuesta.status() === 'error') {
        console.error(`No se pudo buscar el paciente con ID ${id}:`, respuesta.error());
        this.alertar('error', 'No se pudo cargar el paciente', ' Aceptar ');
      }
    });
  }
  private resetearFiltro() {
    this.filtro = { nombre: '', cedula: ''};
    this.filtrarPacientes();
  }
  private filtrarPacientes() {
    this.pageIndex.set(0); // el servicio también vuelve al offset 0
    this.srvPaciente.filtrar(this.filtro);
  }
  onPage(evento: PageEvent) {
    this.pageIndex.set(evento.pageIndex);
    this.pageSize.set(evento.pageSize);
    this.srvPaciente.paginar(evento.pageIndex * evento.pageSize, evento.pageSize);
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

  public mostrarDialogo(titulo: string, datos?: PacienteModel, info?: boolean, id?: number) {
    const dialogRef = this.dialog.open<FrmPaciente, unknown, PacienteCreateInput | false | undefined>(FrmPaciente, {
      width: '50vw',
      maxWidth: '35rem',
      data: {
        title: titulo,
        data: datos,
        info: info
      },
      disableClose : true
    });
    dialogRef.afterClosed().subscribe((pacienteCreado) => {
      if (pacienteCreado === undefined || pacienteCreado === false) {
        return;
      }

      this.srvPaciente.guardar(pacienteCreado, id).subscribe({
        complete: () => {
          this.resetearFiltro();
          this.alertar('check', id === undefined ? 'Datos creados' : 'Datos actualizados', ' Aceptar ');
        },
        error: (error) => {
          // muestra el mensaje que devuelve el backend (ej. cédula o usuario ya registrado)
          this.alertar('error', error.error?.error ?? 'No se pudo guardar el paciente', ' Aceptar ');
        },
      });
    });
  } //Fin de mostrarDialogo  

  onCreate() {
    this.buscarID.set(null);

    this.mostrarDialogo('Nuevo Paciente');
  }
  onEdit(id: number) {
    // Mismo id que la última vez: la señal no cambia, así que se fuerza la recarga
    // (status pasa a 'reloading' y luego a 'resolved', y el effect vuelve a abrir el diálogo con datos frescos)
    if (this.buscarID() === id) {
      this.srvPaciente.pacientePorId.reload();
    }
    this.buscarID.set(id);

    this.srvPaciente.buscarPorId(id);
  }

  onInfo(paciente: number) {
    const datos = this.dataSource().find((fila) => fila.id === paciente);
    if (datos === undefined) {
      return;
    }
    this.alertar('info',
      `Cédula: ${datos.cedula} | Nombre: ${datos.nombre_completo} | ` +
      `Fecha de nacimiento: ${datos.fecha_nacimiento} | Teléfono: ${datos.telefono ?? 'No registrado'}`,
      ' Aceptar ');
  }
  
  onDelete(paciente: number) {
    const dialogRef = this.dialog.open(DialogoGeneral, {
      width: '30vw',
      maxWidth: '20rem',
      data: {
        icono: 'warning',
        texto: '¿Desea eliminar el paciente? Esta acción no se puede deshacer.',
        textoAceptar: ' Eliminar ',
        textoCancelar: ' Cancelar '
      }
    });
    dialogRef.afterClosed().subscribe((confirmado) => {
      if (confirmado !== true) {
        return;
      }

      this.srvPaciente.eliminar(paciente).subscribe({
        complete: () => {
          this.resetearFiltro();
          this.alertar('check', 'Paciente eliminado', ' Aceptar ');
        },
        error: (error) => {
          // ej. 409 si el paciente tiene citas asignadas
          this.alertar('error', error.error?.error ?? 'No se pudo eliminar el paciente', ' Aceptar ');
        },
      });
    });
  }


  onResetPassw(registro: PacienteModel) {
    const dialogRef = this.dialog.open(DialogoGeneral, {
      width: '30vw',
      maxWidth: '20rem',
      data: {
        icono: 'key',
        texto: '¿Desea resetear la contraseña de este usuario? Se le asignará una contraseña temporal.',
        textoAceptar: ' Resetear ',
        textoCancelar: ' Cancelar '
      }
    });
    dialogRef.afterClosed().subscribe((confirmado) => {
      if (confirmado !== true) {
        return;
      }

      // Contraseña temporal de 10 caracteres con letras, número y símbolo
      const temporal = 'Tmp' + Math.random().toString(36).slice(2, 7) + '#1';
      this.srvAuth.resetearPassword(registro.usuario_id!, temporal).subscribe({
        complete: () => {
          this.alertar('key', `Contraseña temporal asignada: ${temporal}`, ' Aceptar ');
        },
        error: (error) => {
          // ejemplo: 403 si el Admin intenta resetear su propia contraseña
          this.alertar('error', error.error?.error ?? 'No se pudo resetear la contraseña', ' Aceptar ');
        },
      });
    });
  }

  onPrint(): void {
    const columnas = ['Id', 'Cédula', 'Nombre', 'Fecha de nacimiento', 'Teléfono'];
    const filas = this.dataSource().map((fila) => [
      fila.id?.toString() ?? '',
      fila.cedula,
      fila.nombre_completo,
      fila.fecha_nacimiento ?? '',
      fila.telefono ?? ''
    ]);
    this.srvPrint.print(columnas, filas, 'Catálogo de pacientes');
  }
  onFilterClose() {
    this.resetearFiltro();
    this.panelFilterState.set(false);
  }
  toggleFilterPanel(): void {
    this.panelFilterState.update((isOpen) => !isOpen);
  }

  onFilterChange() {
    this.filtro.nombre = this.objFilter().nombre;
    this.filtro.cedula = this.objFilter().cedula;
    this.filtrarPacientes();
  }

  ngOnInit(): void {
    this.resetearFiltro();
  }
}