import { Component, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatDialog } from '@angular/material/dialog';
import { form, FormField, FormRoot, maxLength, minLength, required, RootFieldContext, validate } from '@angular/forms/signals';
import { AuthService } from '../../../shared/services/auth.service';
import { DialogoGeneral } from '../dialogo-general/dialogo-general';

type CambioPassword = {
  password_actual: string;
  password_nueva: string;
  password_confirmacion: string;
};

@Component({
  imports: [MatCardModule, MatButtonModule, MatFormFieldModule, MatInputModule, FormRoot, FormField],
  selector: 'app-frm-cambiar-password',
  styleUrl: './frm-cambiar-password.css',
  templateUrl: './frm-cambiar-password.html',
})

export class FrmCambiarPassword {
  private readonly srvAuth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly dialog = inject(MatDialog);

  objPassword = signal<CambioPassword>({
    password_actual: '',
    password_nueva: '',
    password_confirmacion: ''
  });

  // CA-2, la nueva tiene al menos 8 caracteres,
  // es distinta de la actual y coincide con la confirmación
  frmPassword = form(this.objPassword, (s) => {
    required(s.password_actual, {message: 'La contraseña actual es requerida'});

    required(s.password_nueva, {message: 'La nueva contraseña es requerida'});
    minLength(s.password_nueva, 8, {message: 'La nueva contraseña debe tener al menos 8 caracteres'});
    maxLength(s.password_nueva, 64, {message: 'La nueva contraseña no puede tener más de 64 caracteres'});
    validate(s.password_nueva, (context: RootFieldContext<string>): { kind: string; message: string } | null => {
      const value = context.value();
      return value && value === this.objPassword().password_actual
        ? { kind: 'igual', message: 'La nueva contraseña debe ser distinta de la actual' }
        : null;
    });

    required(s.password_confirmacion, {message: 'La confirmación es requerida'});
    validate(s.password_confirmacion, (context: RootFieldContext<string>): { kind: string; message: string } | null => {
      return context.value() !== this.objPassword().password_nueva
        ? { kind: 'diferente', message: 'La confirmación no coincide con la nueva contraseña' }
        : null;
    });
  }, {
    submission: {
      action: async () => {
        this.cambiarPassword();
      }
    }
  });

  private alertar(icono: string, mensaje: string, textoAceptar: string) {
    return this.dialog.open(DialogoGeneral, {
      width: '30vw',
      maxWidth: '20rem',
      data: {
        icono: icono,
        texto: mensaje,
        textoAceptar: textoAceptar
      }
    });
  }

  cambiarPassword() {
    this.srvAuth.cambiarPassword(this.objPassword()).subscribe({
      complete: () => {
        this.alertar('check', 'Contraseña actualizada', ' Aceptar ')
          .afterClosed().subscribe(() => this.router.navigate(['/home']));
      },
      error: (error) => {
        // ejemplo: 422 si la contraseña actual es incorrecta
        const errores = error.error?.errors;
        const mensaje = error.error?.error ?? (errores ? Object.values(errores)[0] as string : 'No se pudo cambiar la contraseña');
        this.alertar('error', mensaje, ' Aceptar ');
      },
    });
  }

  cancelar() {
    this.router.navigate(['/home']);
  }
}


