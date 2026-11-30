import { Component, computed, effect, inject, OnInit, signal } from '@angular/core';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatTableModule } from '@angular/material/table';
import { AdministradorService } from '../../shared/services/administrador-service';
import { AdministradorCreateInput, AdministradorModel } from '../../shared/models/administrador-model';
import { FrmAdministrador } from '../forms/frm-administrador/frm-administrador';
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
};
@Component({
  imports: [MatCardModule, MatButtonModule, MatIconModule, MatTableModule, 
    MatDialogModule, MatExpansionModule, MatFormFieldModule, MatInputModule,
  FormField, MatPaginatorModule],
  selector: 'app-admin-component',
  styleUrl: './admin-component.css',
  templateUrl: './admin-component.html',
})
export class AdminComponent implements OnInit {
  filtro : { nombre: string } = { nombre: ''};
  displayedColumns: string[] = [
    'id',
    'nombre_completo',
    'username',
    'botonera'
  ];
  dataSource = signal<AdministradorModel[]>([]);
  srvAdministrador = inject(AdministradorService);
  private readonly srvPrint = inject(PrintService);
  dialog = inject(MatDialog);
  private readonly srvAuth = inject(AuthService);
  panelFilterState = signal(false);

  // Paginación
  readonly opcionesPagina = [5, 10, 20];
  pageIndex = signal(0);
  pageSize = signal(5);
  totalAdministradores = computed(() => this.srvAdministrador.administradores.value()?.pagination?.total ?? 0);

  objFilter = signal<FilterForm>({
    nombre : ''
  });
  
  frmFilter = form(this.objFilter, (s) => {
    s.nombre;
  });  
  
  constructor() {
    effect(() => {
      const respuesta = this.srvAdministrador.administradores.value();
      if (respuesta !== undefined) {
        this.dataSource.set(respuesta.data);
      }
    });
  }
  
  private resetearFiltro() {
    this.filtro = { nombre: ''};
    this.filtrarAdministradores();
  }

  private filtrarAdministradores() {
    this.pageIndex.set(0); // el servicio también vuelve al offset 0
    this.srvAdministrador.filtrar(this.filtro);
  }

  onPage(evento: PageEvent) {
    this.pageIndex.set(evento.pageIndex);
    this.pageSize.set(evento.pageSize);
    this.srvAdministrador.paginar(evento.pageIndex * evento.pageSize, evento.pageSize);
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

  // Toma el mensaje que devuelve el backend: 'error' (409, 403, 404) o el primero de 'errors' (422)
  private mensajeError(error: any, mensajePorDefecto: string): string {
    const errores = error.error?.errors;
    return error.error?.error ?? (errores ? Object.values(errores)[0] as string : mensajePorDefecto);
  }

  public mostrarDialogo(titulo: string, datos?: AdministradorModel, id?: number) {
    const dialogRef = this.dialog.open<FrmAdministrador, unknown, AdministradorCreateInput | false | undefined>(FrmAdministrador, {
      width: '50vw',
      maxWidth: '35rem',
      data: {
        title: titulo,
        data: datos
      },
      disableClose : true
    });
    dialogRef.afterClosed().subscribe((administradorCreado) => {
      if (administradorCreado === undefined || administradorCreado === false) {
        return;
      }
  
      this.srvAdministrador.guardar(administradorCreado, id).subscribe({
        complete: () => {
          this.resetearFiltro();
          this.alertar('check', id === undefined ? 'Datos creados' : 'Datos actualizados', ' Aceptar ');
        },
        error: (error) => {
          // muestra el mensaje que devuelve el backend (ej. usuario ya registrado)
          this.alertar('error', this.mensajeError(error, 'No se pudo guardar el administrativo'), ' Aceptar ');
        },
      });
    });
  } //Fin de mostrarDialogo  

  onCreate() {
    this.mostrarDialogo('Nuevo Administrativo');
  }

  onEdit(administrador: AdministradorModel) {
    // la tabla ya trae el nombre, no hace falta consultar de nuevo
    this.mostrarDialogo('Editar Administrativo', administrador, administrador.id);
  }

  onDelete(administrador: number) {
    const dialogRef = this.dialog.open(DialogoGeneral, {
      width: '30vw',
      maxWidth: '20rem',
      data: {
        icono: 'warning',
        texto: '¿Desea eliminar el administrativo? Esta acción no se puede deshacer.',
        textoAceptar: ' Eliminar ',
        textoCancelar: ' Cancelar '
      }
    });
    dialogRef.afterClosed().subscribe((confirmado) => {
      if (confirmado !== true) {
        return;
      }
    
      this.srvAdministrador.eliminar(administrador).subscribe({
        complete: () => {
          this.resetearFiltro();
          this.alertar('check', 'Administrativo eliminado', ' Aceptar ');
        },
        error: (error) => {
          // ejemplo: 403 si intenta eliminarse a sí mismo
          this.alertar('error', this.mensajeError(error, 'No se pudo eliminar el administrativo'), ' Aceptar ');
        },
      });
    });
  }

  onResetPassw(registro: AdministradorModel) {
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
    const columnas = ['Id', 'Nombre', 'Usuario'];
    const filas = this.dataSource().map((fila) => [
      fila.id?.toString() ?? '',
      fila.nombre_completo,
      fila.username ?? ''
    ]);
    this.srvPrint.print(columnas, filas, 'Catálogo de administrativos');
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
    this.filtrarAdministradores();
  }

  ngOnInit(): void {
    this.resetearFiltro();
  }
}