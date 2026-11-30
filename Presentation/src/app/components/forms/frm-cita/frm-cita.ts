import { Component, signal, inject, OnInit } from '@angular/core';
import { httpResource } from '@angular/common/http';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatDividerModule } from '@angular/material/divider';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { CitaCreateInput, CitaModel } from '../../../shared/models/cita-model';
import { PacienteModel } from '../../../shared/models/paciente-model';
import { MedicoModel } from '../../../shared/models/medico-model';
import { environment } from '../../../../environments/environment';
import { form, FormField, FormRoot, maxLength, required, RootFieldContext, validate } from '@angular/forms/signals';

// Los select y el datetime-local trabajan con texto
// Se convierte al cerrar el diálogo
type FormCita = {
  paciente_id: string;
  medico_id: string;
  fecha_hora: string;
  motivo: string;
};

interface CitaDialogData {
  title: string;
  data?: CitaModel;
}

@Component({
  imports: [
    MatDialogModule, MatDividerModule, MatButtonModule, MatFormFieldModule, MatInputModule,
    FormRoot, FormField
],
  selector: 'app-frm-cita',
  styleUrl: './frm-cita.css',
  templateUrl: './frm-cita.html',
})

export class FrmCita implements OnInit {
  titulo: string = "";
  private readonly dialogRef = inject(MatDialogRef<FrmCita, CitaCreateInput | undefined>);
  private readonly data = inject<CitaDialogData>(MAT_DIALOG_DATA);
  readonly isEditing = this.data.data !== undefined;

  // Listas para elegir el paciente y el médico (CA-2)
  readonly pacientes = httpResource<{ data: PacienteModel[] }>(() => `${environment.servidor}/pacientes`);
  readonly medicos = httpResource<{ data: MedicoModel[] }>(() => `${environment.servidor}/medicos`);

  objCita = signal<FormCita>({
    paciente_id: '',
    medico_id: '',
    fecha_hora: '',
    motivo: ''
  });

  frmCita = form(this.objCita, (s) => {
    required(s.paciente_id, {message: "El paciente es requerido"});
    required(s.medico_id, {message: "El médico es requerido"});
    required(s.fecha_hora, {message: "La fecha y hora es requerida"});
    // RN-01, no se puede crear ni reprogramar una cita en el pasado
    validate(s.fecha_hora, (context: RootFieldContext<string>): { kind: string; message: string } | null => {
      const value = context.value();
      return value && new Date(value) < new Date()
        ? { kind: 'pasado', message: 'La fecha y hora no puede estar en el pasado' }
        : null;
    });
    // RN-06, el motivo es opcional y tiene un máximo de 500 caracteres
    maxLength(s.motivo, 500, {message: "El motivo no puede tener más de 500 caracteres"});
  }, {
    submission: {
      action: async () => {
        const cita = this.objCita();
        this.dialogRef.close({
          paciente_id: Number(cita.paciente_id),
          medico_id: Number(cita.medico_id),
          // datetime-local envía el formato de fecha 'YYYY-MM-DDTHH:mm'
          // El backend espera 'Y-m-d H:i:s' (RN-08)
          fecha_hora: cita.fecha_hora.slice(0, 16).replace('T', ' ') + ':00',
          motivo: cita.motivo.trim() === '' ? null : cita.motivo.trim(),
        });
      }
    }
  });

  ngOnInit() : void {
    this.titulo = this.data.title;
    if (this.data.data) {
      this.objCita.set({
        paciente_id: String(this.data.data.paciente_id),
        medico_id: String(this.data.data.medico_id),
        // 'Y-m-d H:i:s' del backend a 'YYYY-MM-DDTHH:mm' para el datetime-local, formato fecha
        fecha_hora: this.data.data.fecha_hora.slice(0, 16).replace(' ', 'T'),
        motivo: this.data.data.motivo ?? '',
      });
    }
  }
}

