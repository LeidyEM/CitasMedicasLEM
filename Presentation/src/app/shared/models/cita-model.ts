export interface CitaModel {
  id?: number;
  paciente_id: number;
  paciente_nombre?: string;
  medico_id: number;
  medico_nombre?: string;
  especialidad_nombre?: string;
  fecha_hora: string;
  estado?: string;
  motivo?: string | null;

    //Campos que devuelven "mis-citas" (sp_obtener_citas_medico y sp_obtener_citas_paciente)
  paciente?: string;
  medico?: string;
  especialidad?: string;    
}

export type CitaCreateInput = Omit<CitaModel,
  'id' | 'paciente_nombre' | 'medico_nombre' | 'especialidad_nombre' | 'estado' | 'paciente' | 'medico' | 'especialidad'>;