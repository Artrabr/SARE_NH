# Horários institucionais

## Objetivo

Registrar os horários recorrentes de aulas e atividades institucionais por sala, e permitir que a administração consulte esses horários junto às reservas extraordinárias.

Horários institucionais representam uma recorrência do calendário acadêmico. Não devem ser cadastrados como reservas isoladas para cada semana.

## Informações de cada horário

- Sala à qual o horário se aplica.
- Identificação da atividade, como disciplina e turma.
- Dia da semana.
- Horário de início e término.
- Período de vigência, com data inicial e final do semestre ou ano letivo.
- Situação ativa ou inativa.

O nome da disciplina, turma e responsável pode ser detalhado conforme a necessidade da instituição.

## Regras de funcionamento

- Um horário institucional ocupa a sala no dia da semana correspondente durante seu período de vigência.
- Uma reserva extraordinária não pode ocupar a mesma sala no mesmo dia e em um intervalo que se sobreponha ao horário institucional.
- Horários consecutivos são permitidos. Por exemplo, uma aula que termina às 10h não impede uma reserva que começa às 10h.
- A verificação deve ser aplicada ao consultar a disponibilidade e ao registrar uma reserva, para que não dependa apenas das opções exibidas na tela.
- Horários institucionais e reservas extraordinárias devem permanecer identificáveis como tipos diferentes de ocupação.

## Calendário administrativo

A administração deve poder consultar os horários em um calendário, inicialmente com visualização semanal e filtro por sala.

- Amarelo: horário institucional.
- Verde: reserva extraordinária.
- O estado da reserva extraordinária, como pendente ou confirmada, deve aparecer em texto ou por outro indicador além da cor.

## Fora da primeira versão

Feriados, cancelamentos de aula em datas específicas e reposições podem ser tratados em uma etapa posterior. Se forem necessários para o calendário acadêmico inicial, devem ser definidos antes da implementação.

O perfil detalhado da sala não faz parte deste escopo.

## Ordem sugerida

1. Definir os dados e o período de vigência dos horários institucionais.
2. Criar o cadastro administrativo desses horários.
3. Integrar os horários institucionais à consulta de disponibilidade e à validação de conflitos.
4. Apresentar os horários institucionais e extraordinários no calendário administrativo.
